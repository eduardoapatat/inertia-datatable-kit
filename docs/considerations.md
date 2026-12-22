# Considerations

Things to keep in mind when using the kit or continuing it: decisions taken and why, known limits, and what the frontend must do. The how-to is in [backend.md](backend.md).

## Dates and time zones

### Store in UTC

- Leave `config('app.timezone')` at its default `'UTC'`, as Laravel recommends, and never change it once there is data: every stored time would start meaning another instant.
- Laravel's `dateTime()` and `timestamps()` columns store no zone. The time is understood in `app.timezone`, which is how the kit reads it.

### `date` and `datetime` are different things

| | `date` | `datetime` |
|---|---|---|
| What it is | A day of the calendar (birthday, due date) | An instant (`created_at`, an appointment) |
| Stored as | `2026-12-17` | `2026-12-17 13:00:00` (in `app.timezone`) |
| Sent as | `"2026-12-17"` | `"2026-12-17T13:00:00Z"` (UTC ISO 8601) |
| Time zone | Never goes through one | Shown in the user's zone |

### The "day before" trap

`new Date("2026-12-17")` in JavaScript is midnight UTC. West of UTC (Chile, UTC-3) that is the 16th at 21:00, so the user sees the 16th. The same happens with Laravel's `date` cast serialized by the model (`"2026-12-17T00:00:00.000000Z"`).

- The kit always sends a `date` as `"2026-12-17"`, with or without a cast. It is tested in Santiago and in Tokyo: Santiago alone did not catch the mistake of sending a date through UTC, because there midnight UTC is still the same day.
- **Frontend rule (Vue stage):** format a `date` from its text, never through the browser's zone, for example with `Intl` and `timeZone: 'UTC'`, or `Temporal.PlainDate` where supported. Include a test that runs at UTC-3 and still sees the 17th.
- **Forms:** send the `<input type="date">` value (`"2026-12-17"`) as it is. `new Date(...).toISOString()` can move the day.
- **In the app's own models:** cast day columns as `'immutable_date:Y-m-d'`, so the model also serializes them as `"2026-12-17"`. That is the example in Laravel's own docs (`'birthday' => 'date:Y-m-d'`).

### Saving instants

Eloquent writes a Carbon in its own zone without converting it. `Carbon::parse('2026-12-17 10:00', 'America/Santiago')` is stored as `10:00` and read back as 10:00 UTC, three hours off. Convert first: `->utc()`. A `datetime-local` input sends no offset, so the server must know the user's zone.

### The days of a filter

- A datetime filter's days (`?filter[created_at]=2026-12-17`) run from midnight to midnight in the table's `timezone()`, which is `app.timezone` by default. With UTC that means 21:00 to 21:00 for a Chilean user: override `timezone()` with the users' zone, or the user's own (`auth()->user()->timezone`).
- The last day of a range counts whole (the range ends before the day after it).
- The response sends that zone as `meta.timezone`, and the frontend shows datetimes in it: a row shows on the same day it filters as. Shown in the browser's zone instead, a row from the 16th at 22:00 in Chile would show as "16" but match a filter on the 17th of a UTC table.

### Deadlines

"Today" depends on the zone: compare a due `date` with `today('America/Santiago')`, not `today()`. Otherwise, with the app in UTC, something due on the 17th is already overdue at 21:00 on the 17th in Chile. A deadline with a time ("closes at 14:00") is a `datetime` stored in UTC, with the zone applied once, when saving.

## Database differences the kit hides

| Difference | What the kit does |
|---|---|
| NULL sorts first in MySQL and SQLite, last in Postgres, and MySQL has no `NULLS LAST` | Sorts by `column IS NULL` first: rows without a value go last in both directions everywhere |
| Ties in the sort make offset pagination repeat or skip rows | The primary key is always the last sort, in the direction of the first one |
| Booleans come as 0/1 (MySQL, SQLite), decimals as strings (MySQL, Postgres) | Every value is normalized by the column type |
| Postgres types a parameter by its column: `1.5` or a huge number on an integer column is an error | Numbers are compared as `?::numeric` on Postgres |
| PDO sends decimals to SQLite as text; a computed (derived) column has no numeric affinity, so `31 <= '4.5'` holds | Numbers are compared as `cast(? as numeric)` on SQLite |
| A double holds about 15 significant digits: MySQL and SQLite would compare a rounded number | A number with more than 15 significant digits in the URL is not a number |
| Postgres rejects NUL bytes, SQLite cuts at them, MySQL reads invalid UTF-8 its own way | Text with NUL or invalid UTF-8 is no value at all |
| SQLite has no default escape character in `LIKE` | An explicit `ESCAPE` (one of the two approved raw SQL exceptions) |
| SQLite stores a number over the double range as Infinity, which JSON cannot hold | A non-finite number is sent as `null` (data and facets) |

## Known limits

- **Accents:** search is case-insensitive everywhere but accent-sensitive on Postgres and SQLite (MySQL's collation ignores accents). Fixing it needs database extensions (`unaccent`, ICU).
- **Relations are one level deep:** `category.parent.name` is rejected.
- **To-many columns** are option or text only, and cannot be sorted (a list has no single value).
- **Text columns cannot be faceted:** their filter is "contains", and a list of exact values would contradict it. For a list of existing values, use an option column with the values from the database.
- **Facets cost one query each**, on every request. Mark only the columns whose filter shows them.
- **Computed columns** wrap the whole query in a derived table when they are filtered or sorted. The databases flatten it, but a heavy `addSelect` subquery is still computed for every row the filter reads.
- **`addSelect(DB::raw(...))`** without a previous `select()` drops `select *`: add `select('products.*')` first.
- **PHP turns numeric array keys into integers:** `['10' => 'Ten']` declares the integer option `10`.

## Decisions taken

- **Files to copy, not a package.** The app owns the code and can change it. The cost: updates are copied by hand.
- **Laravel's paginated resource shape**, with the table's additions inside `meta` (`additional()`), not a custom envelope: Laravel's docs, paginator and resources already agree on it.
- **TanStack's state shapes** in `meta.sort` and `meta.filters`, so the frontend passes them to the table as they are.
- **JSON:API style URL** (`sort=-price,name`, `filter[col]`), the same one as `spatie/laravel-query-builder`, but implemented here: spatie throws on invalid input (we normalize) and has no facets, search or response shape.
- **Lists as `filter[status][]=a&filter[status][]=b`, never comma-separated:** values may hold commas.
- **Explicit columns:** nothing is inferred from casts or the schema. What reaches the frontend is what the table declares.
- **Presentation belongs to the frontend:** PHP describes data and queries (type, label, sortable…); formatting and custom cells are Vue/React work.
- **Invalid input never throws:** a bad URL (old link, manual edit, attack) falls back to the default state instead of a 400 or a 500.
- **Our conditions go in through global scopes,** so the table's own `orWhere`s stay grouped (`stock = 0 OR price > 1000` stays one condition next to the filters).
- **`meta.sort` echoes only the requested sort,** not the default one.
- **Relation sort by correlated subquery, not join;** to-many facets cross join the filtered rows under the parent table's name so the relation's own correlation joins them.
- **Computed columns are marked by hand** (`->computed()`), and the query is wrapped only when needed.

## Decisions not taken (yet)

- **Explicit operators and OR between filters** (`filter[sku][starts]=AB`, `filter[status][not][]=x`, `join=or`): skipped because most tables do not need them and they complicate the URL, the SQL and the UI. The URL leaves room for them in brackets. The most likely first ones: `not` for options and `eq` for text. "Has all of" in to-many columns needs them too.
- **`transform()`** (changing each row in PHP, as the original package did): a value computed in PHP cannot be sorted, filtered or searched, and presentation belongs to the frontend. Computed columns in SQL cover the real cases.
- **A base query that is itself a relation** (`$order->items()`): not supported yet; use `Item::query()->whereBelongsTo($order)`.
- **Pivot columns** of a belongsToMany as table columns.
- **CI on GitHub:** to be added when the repository is published.

## For the Vue stage

- Build the column definitions from `meta.columns`; read each cell as `row[column.id]` (ids may contain dots, so TanStack's nested `accessorKey` would look for `row.category.name`).
- Manual mode: `manualPagination`, `manualSorting`, `manualFiltering`, with `rowCount` from `meta.total` and the state from `meta.sort` / `meta.filters`.
- Every change becomes a visit with the new query string (Inertia `router.get` with `preserveState`), never client-side filtering.
- Option filters take their options from `meta.columns[].options` and their counts from `meta.facets`; range filters their bounds from `meta.facets`.
- `multiple: true` columns render a list (badges); their filter is "any of".
- Dates: see the trap above. Datetimes: in the zone from `meta.timezone`.
- Formats (numbers, currency, dates) follow the app's locale with `Intl`, configurable per column.
- `AGENTS.md` is at its ~60 line limit: the frontend details will need their own doc here.
