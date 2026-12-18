<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Routing\Router;
use Orchestra\Testbench\TestCase as Orchestra;
use Tests\Fixtures\Tables\CatalogTable;
use Tests\Fixtures\Tables\CategoriesTable;
use Tests\Fixtures\Tables\ComputedTable;
use Tests\Fixtures\Tables\DatesTable;
use Tests\Fixtures\Tables\DefaultSortedProductsTable;
use Tests\Fixtures\Tables\FacetsTable;
use Tests\Fixtures\Tables\InventoryTable;
use Tests\Fixtures\Tables\NamedProductsTable;
use Tests\Fixtures\Tables\OptionsTable;
use Tests\Fixtures\Tables\ProductsTable;
use Tests\Fixtures\Tables\RelationsTable;
use Tests\Fixtures\Tables\RestockProductsTable;
use Tests\Fixtures\Tables\StockTable;
use Tests\Fixtures\Tables\ToManyTable;

abstract class TestCase extends Orchestra
{
    use LazilyRefreshDatabase {
        migrateFreshUsing as defaultMigrateFreshUsing;
    }

    protected function defineEnvironment($app): void
    {
        // In-memory SQLite by default; MySQL and Postgres come from DB_CONNECTION and Testbench's DB_* variables.
        $app['config']->set('database.default', getenv('DB_CONNECTION') ?: 'testing');
        // The kit's config, as it is once copied into an app's config/.
        $app['config']->set('datatable', require __DIR__.'/../../laravel/config/datatable.php');
    }

    /**
     * @param  Router  $router
     */
    protected function defineRoutes($router): void
    {
        $router->get('/products', fn () => ProductsTable::make());
        $router->get('/named-products', fn () => NamedProductsTable::make());
        $router->get('/default-sorted-products', fn () => DefaultSortedProductsTable::make());
        $router->get('/restock-products', fn () => RestockProductsTable::make());
        $router->get('/stock', fn () => StockTable::make());
        $router->get('/catalog', fn () => CatalogTable::make());
        $router->get('/options', fn () => OptionsTable::make());
        $router->get('/dates', fn () => DatesTable::make());
        $router->get('/dates-cast', fn () => DatesTable::make(withCasts: true));
        $router->get('/dates-santiago', fn () => DatesTable::make(zone: 'America/Santiago'));
        $router->get('/inventory', fn () => InventoryTable::make());
        $router->get('/named-inventory', fn () => InventoryTable::make('inv'));
        $router->get('/relations', fn () => RelationsTable::make());
        $router->get('/categories', fn () => CategoriesTable::make());
        $router->get('/facets', fn () => FacetsTable::make());
        $router->get('/facets-santiago', fn () => FacetsTable::make(zone: 'America/Santiago'));
        $router->get('/facets-tokyo', fn () => FacetsTable::make(zone: 'Asia/Tokyo'));
        $router->get('/named-facets', fn () => FacetsTable::make(tableName: 'fac'));
        $router->get('/to-many', fn () => ToManyTable::make());
        $router->get('/computed', fn () => ComputedTable::make());
        $router->get('/named-computed', fn () => ComputedTable::make(tableName: 'cmp'));
        $router->get('/computed-default-sort', fn () => ComputedTable::make(sort: '-reviews_count'));
        $router->get('/computed-cheap', fn () => ComputedTable::make(cheapOnly: true));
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
