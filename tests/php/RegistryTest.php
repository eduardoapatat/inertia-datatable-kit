<?php

declare(strict_types=1);

use Symfony\Component\Finder\Finder;

/*
 * registry.json lists what `shadcn-vue add` copies into an app. It is built from the files on
 * disk: a new or removed one fails this test until UPDATE_REGISTRY=1 composer test.
 */

/** What the Laravel Vue starter kit already has. Listed, its components would ask to be overwritten. */
const STARTER_KIT_COMPONENTS = ['badge', 'button', 'checkbox', 'dropdown-menu', 'input', 'select', 'separator'];

const STARTER_KIT_PACKAGES = ['@inertiajs/vue3', '@lucide/vue', 'reka-ui', 'vue'];

const REGISTRY_PACKAGES = [
    '@internationalized/date' => '^3',
    '@tanstack/vue-table' => '^9',
];

/**
 * Each file with its place in the app: its path without the source folder, as `cp -r` leaves it.
 *
 * @return list<array{path: string, type: string, target: string}>
 */
function registryFiles(string $source): array
{
    $files = [];

    foreach (Finder::create()->files()->in(dirname(__DIR__, 2)."/{$source}")->sortByName() as $file) {
        $path = $file->getRelativePathname();
        $files[] = ['path' => "{$source}/{$path}", 'type' => 'registry:file', 'target' => "~/{$path}"];
    }

    return $files;
}

/**
 * What the Vue files import from outside the kit: npm packages and the app's ui components.
 *
 * @return array{packages: list<string>, components: list<string>}
 */
function vueImports(): array
{
    $packages = [];
    $components = [];

    foreach (Finder::create()->files()->in(dirname(__DIR__, 2).'/vue') as $file) {
        preg_match_all("/\\sfrom '([^']+)'/", $file->getContents(), $matches);

        foreach ($matches[1] as $module) {
            if (str_starts_with($module, '@/components/ui/')) {
                $components[] = substr($module, strlen('@/components/ui/'));
            } elseif (! str_starts_with($module, '@/')) {
                $packages[] = $module;
            }
        }
    }

    sort($packages);
    sort($components);

    return ['packages' => array_values(array_unique($packages)), 'components' => array_values(array_unique($components))];
}

it('lists every file of the kit, and what they need', function (): void {
    $php = registryFiles('laravel');
    $registry = [
        '$schema' => 'https://shadcn-vue.com/schema/registry.json',
        'name' => 'inertia-datatable-kit',
        'homepage' => 'https://github.com/eduardoapatat/inertia-datatable-kit',
        'items' => [
            [
                'name' => 'data-table',
                'type' => 'registry:block',
                'title' => 'Data table for Laravel, Inertia and Vue',
                'description' => 'A server-side data table: the Laravel classes and the Vue components.',
                'dependencies' => array_map(fn (string $name, string $version): string => "{$name}@{$version}", array_keys(REGISTRY_PACKAGES), REGISTRY_PACKAGES),
                'registryDependencies' => array_values(array_diff(vueImports()['components'], STARTER_KIT_COMPONENTS)),
                'files' => [...$php, ...registryFiles('vue')],
            ],
            [
                'name' => 'data-table-php',
                'type' => 'registry:item',
                'title' => 'Data table for Laravel, without components',
                'description' => 'Only the Laravel classes and their config: a paginated, sortable and filterable JSON response.',
                'files' => $php,
            ],
        ],
    ];
    $file = dirname(__DIR__, 2).'/registry.json';

    if (getenv('UPDATE_REGISTRY') === '1') {
        file_put_contents($file, json_encode($registry, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");
    }

    $saved = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

    expect($saved)->toBe($registry, 'The files of the kit changed: regenerate registry.json with UPDATE_REGISTRY=1 composer test.');
});

it('installs every package the components import', function (): void {
    $known = [...STARTER_KIT_PACKAGES, ...array_keys(REGISTRY_PACKAGES)];

    expect(array_values(array_diff(vueImports()['packages'], $known)))->toBe([])
        ->and(array_values(array_diff(array_keys(REGISTRY_PACKAGES), vueImports()['packages'])))->toBe([]);
});
