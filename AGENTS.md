# inertia-datatable-kit

Server-side DataTable for Laravel + Inertia, distributed as files to copy into an app (like shadcn), not as a package. PHP ≥ 8.3, Laravel 12 and 13. Vue first, React later.

The original package (`eduardoapatat/laravel-inertia-datatable`) is the reference for behaviour, fixes and regression tests, but every feature is redesigned here stage by stage, not copied.

Guide for users of the kit: `docs/backend.md`; decisions, limits and time zones: `docs/considerations.md`; frontend and demo: `docs/frontend.md`.

## Layout

- `laravel/`: copied as-is onto the app root (`cp -r laravel/. my-app/`). Mirrors the destination paths: `app/DataTable/` (namespace `App\DataTable`), `config/`, `lang/`.
- An app's own tables extend `App\DataTable\DataTable` and live in `app/Tables/` (fixtures: `tests/php/Fixtures/Tables`).
- `vue/`, `react/`: frontend files, also mirroring the destination (`resources/js/...`).
- `tests/php/`: Pest + Testbench over `laravel/`. Fixtures in `tests/php/Fixtures` (namespace `Tests\Fixtures`). Never copied.
- `demo/`: a Laravel Vue starter kit app with the kit copied in, never committed (`bin/demo setup` builds it). `demo-src/` holds what the demo adds (models, seeder, `ProductsTable`, pages, browser tests); `tests/js/` the Vitest tests. `bin/demo sync` copies `laravel/`, `vue/`, `demo-src/` and `tests/js/` into it.
- `registry.json`: what `shadcn-vue add eduardoapatat/inertia-datatable-kit/data-table` copies (`data-table-php`: only `laravel/`). Never by hand: after adding, removing or renaming a kit file, `UPDATE_REGISTRY=1 composer test` (`tests/php/RegistryTest.php` checks it).
- `composer.json` is dev-only: it exists to test the kit, the app that copies the files does not install anything from it.

## Commands

- `composer ci:check`: Pint (test), PHPStan level max and Pest, then `bin/demo check` (the demo's own `composer ci:check`: `vp check`, `vue-tsc`, Pint, PHPStan, Pest with browser tests; and Vitest). The single verification command; it needs `bin/demo setup` once.
- `composer test`: Pest only.
- MySQL and Postgres (`compose.yaml`, dev only): `docker compose up -d --wait`, then
  `env DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=33306 DB_DATABASE=testing DB_USERNAME=root DB_PASSWORD=password composer test`
  or `env DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=55432 DB_DATABASE=testing DB_USERNAME=postgres DB_PASSWORD=password composer test`.
  Run both when touching anything that builds SQL: sorting and NULL handling differ per database.
- CI: `.github/workflows/ci.yml` runs the parts of `ci:check` on every push to `main` and pull request: the kit's tests on PHP 8.3 to 8.5 with Laravel 12 and 13, also on MySQL and Postgres, and the demo built from the latest starter kit (a change there can fail the `demo` job alone).

## Verifying at runtime

- Response = Laravel's paginated resource (`data`, `links`, `meta`); the table adds `per_page_options`, `max_sorts`, `timezone`, `sort`, `filters`, `search`, `row_key`, `columns` and `facets` inside `meta` via `additional()`. No other top-level keys. `toArray()` (the Inertia prop) gives the same payload.
- In the browser: `bin/demo serve` (seeds 500 products), log in as `test@example.com` / `password`, open `/products`.
- Tables implement `Responsable`: tests hit real routes (`get('/products?page=2')`) and assert on the JSON the frontend receives.
- `tests/php/Feature/FrontendContractTest.php` keeps `tests/js/fixtures/contract.json` (canonical query strings and the meta they get); the Vitest tests rebuild each query from its meta. After a contract change: `UPDATE_CONTRACT=1 composer test`. Format the kit's `.ts`/`.vue` with `bin/demo fmt`.
- `tests/php/Feature/OracleTest.php` compares hundreds of seeded random query strings (valid and invalid) with an in-memory model of this contract, on every database; `HostileInputTest.php` sends NUL bytes, invalid UTF-8 and malformed shapes to every parameter. A change to the contract updates that model in the same change.

## Boundaries

- `App\DataTable` only uses itself, PHP and `Illuminate` (arch test): it must work when copied into any app.
- PHP describes data and queries (type, sortable, filterable, searchable, relation, label). Presentation (formatting, custom cells) belongs to the frontend.
- Columns are explicit (`Column::text('name')`): no inference from casts or the schema.
- A column from a to-one relation (belongsTo, hasOne, hasOneThrough, morphOne) has the path as its id, one level: `Column::text('category.name')`. The path is the key everywhere: `data` (flat, `"category.name": "Books"`), `sort=category.name`, `filter[category.name]=x`, `meta`. A missing related row is an empty value.
- A column from a to-many relation (hasMany, morphMany, belongsToMany, hasManyThrough) uses the same path and gives a list (`[]` without values): declared options in their order then unknown values, text sorted; `meta.columns` marks it `multiple: true`. Only option and text columns, never sortable (LogicException). Its filter keeps rows where some value matches, `[empty]` means no related value, and a facet counts each row once per value.
- `->computed()` columns are aliases of `query()`'s select (`withCount`, `withSum`, an `addSelect` subquery or expression): sortable, filterable, searchable and faceted like any other; not on a relation path.
- Query string contract: `page`, `per_page`, `sort=-price,name` (JSON:API), `search`, `filter[col]=value` (operator implied by the column type), lists as `filter[status][]=a&filter[status][]=b` (never comma-separated: values may hold commas). Explicit operators, when they come, go in brackets (`filter[price][gte]=10`), never as a value prefix. `meta.sort` and `meta.filters` use TanStack's `SortingState` and `ColumnFiltersState` shapes; filter values follow the shape of TanStack's built-in filter for the type (text: string; number: [min, max]; boolean: true/false; options: the declared values, typed, in the order of the options; date and datetime: [from, to] as `YYYY-MM-DD`, whole days). Every filterable column also takes `filter[col][empty]=true|false` (echoed as `empty` next to `value`): alone it keeps only the rows without/with a value; next to a range or options, `true` adds the rows without a value with OR, inside that column's group.
- `->faceted()` columns get `meta.facets[id]` (always an object): options and booleans as `[{value, count}]` in declared order, 0 included, then `{value: null, count}`; numbers and days as `{min, max, empty}`, `empty` counting the rows without a value (a datetime's days in the table's `timezone()`). Counted over the table's query, the search and every filter but the column's own (TanStack's faceted row model). Text columns cannot be faceted.

## Invariants

- Only declared columns (plus the row key) ever reach the response: never the whole model.
- Each value in `data` has the JSON shape of its column type (number → int|float, boolean → bool, option → the declared value, date → `"2026-12-17"`, datetime → UTC ISO 8601 `"2026-12-17T13:00:00Z"`, or null), whatever the database or the model casts return.
- Every value read from the query string is validated; invalid input (also text with a NUL byte or invalid UTF-8) falls back to the default, it never throws or reaches SQL.
- The echoed state (`meta.sort`, `meta.filters`, `meta.search`) sent back as a query string gives the same state and rows, and the same request gives the same rows on every database.
- Sort order is the same on every database: rows without a value last in both directions, the primary key as the last tie-breaker.
- Raw SQL only with identifiers that passed an allow-list and `wrap()`. Larastan rejects non-literal raw SQL; each exception (nulls-last sorting, the SQLite LIKE ESCAPE) carries a `@phpstan-ignore argument.type` with the reason next to it.

## Pitfalls

- Fixture migrations run through `migrateFreshUsing()`, not `loadMigrationsFrom()`: on Postgres the latter's rollback deadlocks with the open test transaction.
- `tests/Pest.php` lives in `tests/`, not `tests/php/`: Pest only reads it from the test root.
- Conditions added to the table's `query()` go in through a global scope (`withGlobalScope`), so Eloquent groups the table's own `orWhere`s instead of mixing them with ours.
- Relation columns filter and search through `whereHas()` and sort through correlated subqueries, never joins (a join repeats rows and leaves `id` ambiguous); both keep the relation method's own `where`s. To-many facets cross join the filtered rows under the parent table's name, so the existence query's own correlation joins them. A self-referencing relation renames its related table to an alias: qualify through the related query, and build a new relation for each subquery.
- SQL cannot use a select alias in WHERE: when a request filters, searches, sorts or facets a computed column, `query()` is wrapped as a derived table named as the table (`select * from (query) as products`), built without the model's scopes (they ran inside). Without one, nothing is wrapped. SQLite gets numbers as `cast(? as numeric)`: PDO sends decimals as text and a derived column has no numeric affinity.
- Numbers from the query string go through `NumberValue::parse()`: plain decimals with at most 15 significant digits (a double holds no more, so MySQL and SQLite would compare a rounded number and the echo could not be sent back). On Postgres they are compared as `?::numeric` (`whereNumber()`): bound to an integer column, `1.5` or a number over its range is an error there, not "no rows".
- A `date` never goes through a time zone (east of UTC its midnight is the day before in UTC). A `datetime` without an offset is read in `app.timezone`, where Laravel writes it; the days of its filter are in the table's `timezone()`, and a range ends before the day after its last day, so that day counts whole.
