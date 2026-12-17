# inertia-datatable-kit

Server-side DataTable for Laravel + Inertia, distributed as files to copy into an app (like shadcn), not as a package. PHP ≥ 8.3, Laravel 12 and 13. Vue first, React later.

The original package (`eduardoapatat/laravel-inertia-datatable`) is the reference for behaviour, fixes and regression tests, but every feature is redesigned here stage by stage, not copied.

## Layout

- `laravel/`: copied as-is onto the app root (`cp -r laravel/. my-app/`). Mirrors the destination paths: `app/DataTable/` (namespace `App\DataTable`), `config/`, `lang/`.
- An app's own tables extend `App\DataTable\DataTable` and live in `app/Tables/` (fixtures: `tests/php/Fixtures/Tables`).
- `vue/`, `react/`: frontend files, also mirroring the destination (`resources/js/...`).
- `tests/php/`: Pest + Testbench over `laravel/`. Fixtures in `tests/php/Fixtures` (namespace `Tests\Fixtures`). Never copied.
- `composer.json` is dev-only: it exists to test the kit, the app that copies the files does not install anything from it.

## Commands

- `composer ci:check`: Pint (test), PHPStan level max and Pest. The single verification command.
- `composer test`: Pest only.

## Verifying at runtime

- Response = Laravel's paginated resource (`data`, `links`, `meta`); the table adds `per_page_options`, `row_key` and `columns` inside `meta` via `additional()`. No other top-level keys. `toArray()` (the Inertia prop) gives the same payload.
- Tables implement `Responsable`: tests hit real routes (`get('/products?page=2')`) and assert on the JSON the frontend receives.
- Default database is in-memory SQLite. MySQL and Postgres: set `DB_CONNECTION=mysql|pgsql` plus Testbench's `DB_*` variables.

## Boundaries

- `App\DataTable` only uses itself, PHP and `Illuminate` (arch test): it must work when copied into any app.
- PHP describes data and queries (type, sortable, filterable, searchable, relation, label). Presentation (formatting, custom cells) belongs to the frontend.
- Columns are explicit (`Column::text('name')`): no inference from casts or the schema.

## Invariants

- Only declared columns (plus the row key) ever reach the response: never the whole model.
- Every value read from the query string is validated; invalid input falls back to the default, it never throws or reaches SQL.

## Pitfalls

- Fixture migrations run through `migrateFreshUsing()`, not `loadMigrationsFrom()`: on Postgres the latter's rollback deadlocks with the open test transaction.
- `tests/Pest.php` lives in `tests/`, not `tests/php/`: Pest only reads it from the test root.
