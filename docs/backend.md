# Backend guide

How the Laravel side of the kit works: what to copy, how to declare a table, what the frontend receives and what each part of the URL means. For the things to keep in mind (time zones, limits, decisions not taken), see [considerations.md](considerations.md).

## 1. What it is

A server-side data table for Laravel + Inertia. The server paginates, sorts, searches, filters and computes facets; the frontend (TanStack Table in manual mode) only renders the state the server sends back.

It is not a package: like shadcn, the files are copied into the app and become the app's own code.

- PHP ≥ 8.3, Laravel 12 and 13.
- `App\DataTable` only uses PHP and `Illuminate` (an arch test enforces it).
- Works the same on SQLite, MySQL and Postgres (the tests run on the three).

## 2. Install

```bash
cp -r laravel/. my-app/
```

That copies:

| File | What it is |
|---|---|
| `app/DataTable/DataTable.php` | The base class of every table |
| `app/DataTable/Column.php` | The column declaration (`Column::text('name')`) |
| `app/DataTable/ColumnType.php`, `ColumnOption.php` | Column types and option values |
| `app/DataTable/SortItem.php`, `FilterItem.php`, `NumberRange.php`, `NumberValue.php`, `DateRange.php` | Parsed request state (value objects) |
| `config/datatable.php` | Defaults: page sizes, max sorts, search and filter limits |

Nothing is installed with composer: the kit only needs Laravel.

## 3. A table

A table extends `DataTable` and declares two things: the query and the columns. The app's tables live in `app/Tables/`.

```php
namespace App\Tables;

use App\DataTable\Column;
use App\DataTable\DataTable;
use App\Enums\ProductStatus;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;

final class ProductsTable extends DataTable
{
    public function query(): Builder
    {
        return Product::query()->withCount('reviews');
    }

    public function columns(): array
    {
        return [
            Column::text('name')->sortable()->searchable()->filterable(),
            Column::number('price')->sortable()->filterable()->faceted(),
            Column::boolean('featured')->filterable()->faceted(),
            Column::option('status', ProductStatus::class)->sortable()->searchable()->filterable()->faceted(),
            Column::date('released_on')->sortable()->filterable(),
            Column::dateTime('created_at')->sortable()->filterable(),
            Column::text('category.name')->label('Category')->sortable()->filterable(),
            Column::option('tags.name', ['sale' => 'On sale', 'eco' => 'Eco'])->filterable()->faceted(),
            Column::number('reviews_count')->computed()->sortable()->filterable(),
        ];
    }
}
```

Use it from a route or a controller:

```php
// As an Inertia prop
return Inertia::render('Products/Index', ['products' => ProductsTable::make()]);

// As JSON (an API endpoint): it implements Responsable
Route::get('/api/products', fn () => ProductsTable::make());
```

`make(...$args)` passes its arguments to the constructor, so a table can take parameters (`OrdersTable::make($customer)`).

### What a table can override

| Method | Default | What it does |
|---|---|---|
| `query()` | required | The base rows. Its own `where` / `orWhere` stay grouped (they go in as they are, ours go in through global scopes) |
| `columns()` | required | The declared columns, in display order |
| `name()` | `null` | Prefix for the URL parameters (`users` → `users_page`, `users_sort`…), for two tables on one page |
| `perPage()` | `config('datatable.per_page')` (10) | Rows per page when the request asks for no valid size |
| `perPageOptions()` | `config('datatable.per_page_options')` ([10, 20, 30, 50]) | The sizes a request may ask for |
| `defaultSort()` | none (primary key) | Sort when the request has none, same syntax as `?sort=` (`'-created_at,name'`); may use any attribute |
| `maxSorts()` | `config('datatable.max_sorts')` (3) | How many columns a request may sort by at once |
| `timezone()` | `config('app.timezone')` | The zone of the days in datetime filters and facets (see considerations) |

## 4. Columns

### Types

| Factory | Value in `data` | Filter (`?filter[id]=`) | Search |
|---|---|---|---|
| `Column::text('name')` | string | contains (case-insensitive) | contains |
| `Column::number('price')` | int or float | range `[gte]` / `[lte]`, or one exact value | exact number |
| `Column::boolean('featured')` | true / false | `true` / `false` (also `1` / `0`) | no (throws) |
| `Column::option('status', Enum::class)` | the declared value, typed | one or several of the options | by label |
| `Column::date('released_on')` | `"2026-12-17"` | range of whole days | no (throws) |
| `Column::dateTime('created_at')` | `"2026-12-17T13:00:00Z"` (UTC) | range of whole days in `timezone()` | no (throws) |

Every value in `data` has the JSON shape of its type whatever the database or the model casts return (MySQL booleans as 0/1, Postgres decimals as strings, a `date` cast at midnight…), or `null`.

### Modifiers

| Modifier | What it does |
|---|---|
| `->label('Price')` | The header; translated with `__()`. Default: the id as a headline (`category.name` → "Category Name") |
| `->sortable()` | May be sorted |
| `->searchable()` | Takes part in the global search |
| `->filterable()` | Takes `?filter[id]=` and `?filter[id][empty]=` |
| `->faceted()` | Sends option counts or min/max in `meta.facets` (needs `filterable()`; not on text) |
| `->computed()` | The value is an alias of `query()`'s select (see §9) |

### Options

```php
Column::option('status', ProductStatus::class)                                  // a backed enum: labels from the case names
Column::option('status', ProductStatus::class, fn (ProductStatus $s) => $s->label())  // labels from the enum
Column::option('priority', [1 => 'High', 2 => 'Medium', 3 => 'Low'])           // value => label
Column::option('category_id', Category::query()->pluck('name', 'id')->all())   // values from the database
```

Labels go through `__()`. Values keep their type (an `int` option comes back as an `int`). A stored value no option declares is sent as it is.

## 5. The URL (query string)

The state lives in the URL, so a link or a reload shows the same page. Every value is validated: anything invalid falls back to the default, it never throws and never reaches SQL.

| Parameter | Example | Rules |
|---|---|---|
| `page` | `?page=2` | Positive integer; a page past the last shows the last one |
| `per_page` | `?per_page=20` | Only one of `perPageOptions()` |
| `sort` | `?sort=-price,name` | JSON:API: comma-separated ids, `-` for descending; only sortable columns, first mention of each, at most `maxSorts()` |
| `search` | `?search=red table` | Trimmed, cut at 100 chars and 10 words; every word must match some searchable column |
| `filter[id]` | `?filter[name]=mesa` | Shape depends on the type (below) |
| `filter[id][empty]` | `?filter[sku][empty]=true` | `true`: only rows without a value; `false`: only rows with one |

Filter shapes:

```
?filter[name]=mesa                                        text: contains
?filter[price][gte]=10&filter[price][lte]=50              number: range (either bound alone works)
?filter[price]=30                                         number: exactly 30
?filter[featured]=true                                    boolean
?filter[status][]=draft&filter[status][]=active           options: any of them (never comma-separated)
?filter[released_on][gte]=2026-12-01&filter[released_on][lte]=2026-12-15   days, both inclusive
?filter[released_on]=2026-12-17                           one day
?filter[price][gte]=100&filter[price][empty]=true         a value OR no value (inside that column)
```

- Different columns combine with AND.
- Text with a NUL byte or invalid UTF-8 is no value at all (it would mean something else on each database).
- Numbers: plain decimals, at most 15 significant digits (`1e3`, `0x1A`, `+30` are not numbers).
- Days: strict `YYYY-MM-DD` and a real date (`2026-02-30` is dropped). A range given backwards is swapped.
- Two tables on one page: give one a `name()` and its parameters get the prefix (`inv_page`, `inv_filter[...]`).

## 6. The response

Laravel's paginated resource shape (`data`, `links`, `meta`). Everything the table adds goes inside `meta`; there are no other top-level keys. The Inertia prop (`toArray()`) and the JSON response are the same payload.

```json
{
  "data": [
    { "id": 1, "name": "Mesa", "price": 100, "featured": true, "status": "active",
      "released_on": "2026-12-17", "created_at": "2026-12-17T13:00:00Z",
      "category.name": "Muebles", "tags.name": ["sale", "eco"], "reviews_count": 2 }
  ],
  "links": { "first": "…?page=1", "last": "…?page=3", "prev": null, "next": "…?page=2" },
  "meta": {
    "current_page": 1, "last_page": 3, "per_page": 10, "total": 25, "from": 1, "to": 10,
    "path": "…", "links": ["… Laravel's page links …"],
    "per_page_options": [10, 20, 30, 50],
    "max_sorts": 3,
    "timezone": "UTC",
    "sort": [{ "id": "price", "desc": true }],
    "filters": [{ "id": "status", "value": ["active"] }, { "id": "price", "value": [10, null], "empty": true }],
    "search": "mesa",
    "row_key": "id",
    "columns": [
      { "id": "name", "type": "text", "label": "Name", "sortable": true, "searchable": true, "filterable": true },
      { "id": "status", "type": "option", "label": "Status", "sortable": true, "searchable": true, "filterable": true,
        "options": [{ "value": "draft", "label": "Draft" }, { "value": "active", "label": "Active" }] },
      { "id": "tags.name", "type": "option", "label": "Tags Name", "sortable": false, "searchable": false, "filterable": true,
        "options": [{ "value": "sale", "label": "On sale" }, { "value": "eco", "label": "Eco" }], "multiple": true }
    ],
    "facets": {
      "status": [{ "value": "draft", "count": 3 }, { "value": "active", "count": 12 }, { "value": null, "count": 4 }],
      "price": { "min": 0, "max": 2490, "empty": 3 }
    }
  }
}
```

- `data`: only the row key and the declared columns, never the whole model.
- `meta.max_sorts`: how many columns a request may sort by (`maxSorts()`), so the frontend stops offering more.
- `meta.timezone`: the table's `timezone()`, where a datetime filter's days run from midnight to midnight. The frontend shows datetimes in it, so the day a row shows is the day it filters as.
- `meta.sort` and `meta.filters` use TanStack's `SortingState` and `ColumnFiltersState`. Filter values follow the shape of TanStack's built-in filter for the type: text a string, number `[min, max]`, boolean `true`/`false`, options the typed values in option order, dates `[from, to]`. `empty` appears only when it was asked.
- `meta.sort` echoes only the requested sort, not the default one (showing the default as the user's choice would make it impossible to remove).
- The echo sent back as a query string gives the same state and the same rows. The tests check it for every random query.
- `meta.facets` is always an object (`{}` without faceted columns).

## 7. Relations

### To-one: belongsTo, hasOne, hasOneThrough, morphOne

The id is the path, one level deep:

```php
Column::text('category.name')->sortable()->searchable()->filterable(),
Column::number('detail.weight')->sortable()->filterable()->faceted(),
```

- The path is the key everywhere: `data` (`"category.name": "Muebles"`, flat), `?sort=category.name`, `?filter[category.name]=mueb`, `meta`.
- Any column type works.
- A missing related row is an empty value: it sorts last and matches `[empty]=true`.
- The relation is eager loaded once per page (no N+1).
- Filters and search go through `whereHas()`; sorting through a correlated subquery, never a join (a join repeats rows and makes `id` ambiguous). Both keep the `where`s of the relation method (`belongsTo(...)->where('active', true)`).
- A relation that does not exist, a method that is not a relation, a `morphTo` or a nested path (`category.parent.name`) throws a `LogicException` with the fix in its message.

### To-many: hasMany, morphMany, belongsToMany, hasManyThrough

Same path syntax; the relation type decides:

```php
Column::option('tags.name', ['sale' => 'On sale', 'eco' => 'Eco'])->searchable()->filterable()->faceted(),
Column::text('reviews.author')->searchable()->filterable(),
```

- The value is a list (`[]` without values): distinct values, declared options in their order then unknown ones, text sorted.
- `meta.columns[]` has `multiple: true`.
- The filter keeps the rows where some value matches (TanStack's `arrIncludesSome`); `[empty]=true` keeps the rows without any related value.
- A facet counts each row once in each option it has (counts may add up to more than the rows).
- Only option and text columns, and never sortable: both throw a `LogicException`.

## 8. Facets

`->faceted()` fills `meta.facets[id]` with what the column's filter can offer:

| Type | Facet |
|---|---|
| option, boolean | `[{ value, count }]`: every declared option in order (0 included), then `{ value: null, count }` for the rows without a value |
| number | `{ min, max, empty }`: `empty` counts the rows without a value |
| date | `{ min, max, empty }`, bounds as days |
| datetime | `{ min, max, empty }`, bounds as days in the table's `timezone()` |

Counted over the table's query, the search and every filter except the column's own (TanStack's faceted row model). After picking "Active", the other options still show how many rows they would add. One extra query per faceted column.

## 9. Computed columns

A value the query computes (a count, a sum, a subquery, an expression) can be a column:

```php
public function query(): Builder
{
    return Product::query()
        ->withCount('reviews')
        ->withSum('orders', 'total')
        ->addSelect(DB::raw('price * stock as stock_value'));
}

Column::number('reviews_count')->computed()->sortable()->filterable()->faceted(),
Column::number('orders_sum_total')->computed()->sortable(),
Column::number('stock_value')->computed()->sortable()->filterable(),
```

- Sortable, filterable, searchable and faceted like any other column.
- SQL cannot use a select alias in `WHERE`, so when a request filters, searches, sorts or facets a computed column, the kit wraps the query: `select * from (query()) as products`. Without one, the query runs as it is.
- Mark them yourself: the kit does not guess. A computed column the query does not select throws a `LogicException`; `computed()` on a relation path too.
- `addSelect(DB::raw(...))` alone replaces the default `select *`: add `select('products.*')` first (`withCount()` already does).

## 10. Configuration

`config/datatable.php`:

| Key | Default | Meaning |
|---|---|---|
| `per_page` | 10 | Default page size |
| `per_page_options` | [10, 20, 30, 50] | Allowed page sizes |
| `max_sorts` | 3 | Columns a request may sort by at once |
| `max_search_length` | 100 | Characters of `?search=` |
| `max_search_words` | 10 | Words of `?search=` (each one is one more condition) |
| `max_filter_length` | 100 | Characters of a text filter |

Each table can override the first three with its methods.

## 11. How it is verified

- `composer ci:check`: Pint, PHPStan at level max and Pest. `composer test`: Pest only.
- MySQL and Postgres run in Docker (`docker compose up -d --wait`); the commands are in `AGENTS.md`.
- Feature tests hit real routes and check the JSON the frontend receives, one file per feature (`tests/php/Feature`).
- `OracleTest`: 20 seeds × 15 random query strings, valid and invalid, compared with an in-memory model of the contract on every database, plus the echo sent back, the pagination links and a named table.
- `HostileInputTest`: NUL bytes, invalid UTF-8, SQL injection, huge input and malformed shapes in every parameter. The response is always well formed.
- Every behaviour was also checked by mutation: breaking it on purpose must make a test fail.

## 12. History

Built stage by stage, one commit each:

| Stage | Commit |
|---|---|
| 0 Setup | `chore: set up kit repository with tests and static analysis` |
| 1 Pagination | `feat: add data table with pagination` |
| 2 Sorting | `feat: add sorting to data tables` |
| 3 Search | `feat: add global search to data tables` |
| 4a Text filters | `feat: add text column filters` |
| 4b Number filters | `feat: add number range filters and exact number search` |
| 4c Booleans, empty | `feat: add boolean columns and empty filters` |
| 4d Options | `feat: add option columns for enums and value lists` |
| Hardening | `fix: reject unsafe text and over-precise numbers in the query string` |
| 4e Dates | `feat: add date and datetime columns` |
| 5a To-one relations | `feat: add columns from to-one relations` |
| 5b Facets | `feat: add facets with option counts and range bounds` |
| 5c To-many relations | `feat: add columns from to-many relations` |
| 5d Computed columns | `feat: add computed columns from aliases of the table query` |

Next: the Vue frontend (TanStack Table + shadcn-vue) with a demo app, then React.
