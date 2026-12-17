<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    use LazilyRefreshDatabase {
        migrateFreshUsing as defaultMigrateFreshUsing;
    }

    protected function defineEnvironment($app): void
    {
        // In-memory SQLite by default; MySQL and Postgres come from DB_CONNECTION and Testbench's DB_* variables.
        $app['config']->set('database.default', getenv('DB_CONNECTION') ?: 'testing');
    }

    /**
     * The fixture migrations run inside migrate:fresh. With loadMigrationsFrom(), Testbench
     * rolls back after every test while the test transaction is still open, and on Postgres
     * that DROP waits for the lock forever.
     *
     * @return array<string, mixed>
     */
    protected function migrateFreshUsing(): array
    {
        /** @var array<string, mixed> $defaults */
        $defaults = $this->defaultMigrateFreshUsing();

        return [
            ...$defaults,
            '--path' => __DIR__.'/Fixtures/migrations',
            '--realpath' => true,
        ];
    }
}
