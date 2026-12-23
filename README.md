# inertia-datatable-kit

[![CI](https://github.com/eduardoapatat/inertia-datatable-kit/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/eduardoapatat/inertia-datatable-kit/actions/workflows/ci.yml)

A server-side data table for Laravel + Inertia, as files you copy into your app (like shadcn), not as a package. The server paginates, sorts, searches, filters and counts facets; the frontend, TanStack Table in manual mode, renders the state the server sends back and turns every change into an Inertia visit.

- PHP ≥ 8.3, Laravel 12 and 13. The same results on SQLite, MySQL and Postgres.
- Vue 3 on the Laravel Vue starter kit (Inertia 3, shadcn-vue, Reka UI, Tailwind 4). React is planned.
- The state lives in the URL: `?page=2&sort=-price,name&search=desk&filter[status][]=active&filter[price][gte]=10`. A link gives the same rows to anyone.
- Every value from the query string is validated; invalid input falls back to the default and never reaches SQL.

## Install

In an app made from the Laravel Vue starter kit:

```bash
pnpm dlx shadcn-vue@latest add eduardoapatat/inertia-datatable-kit/data-table
```

It copies the files, adds the npm packages and the shadcn-vue components the starter kit lacks. When it asks to overwrite a component the app already has (button, dialog…), answer no, the default: the kit uses your components, whatever their style. Nothing is installed with composer.

It also prints `Failed to transform imports in app/DataTable/….php`: the CLI tries to read the PHP files as JavaScript, and leaves them as they are.

- **One version**: add a tag or a commit's full hash, `…/data-table#<commit>`.
- **Update**: commit your work and run the command again. It asks about each file that differs, so say yes only to the kit's. `--overwrite` does not ask, and replaces your own button and dialog too.
- **Only the backend**, for any Laravel app: `…/inertia-datatable-kit/data-table-php`.

Or by hand, from a clone of this repository (`my-app` is your app's path):

```bash
cp -r laravel/. my-app/
cp -r vue/. my-app/
cd my-app
pnpm add @tanstack/vue-table @internationalized/date
pnpm dlx shadcn-vue@latest add table popover command slider range-calendar
```

What lands in your app:

| Path | What it is |
|---|---|
| `app/DataTable/` | The backend: columns, filters, sorting, facets |
| `config/datatable.php` | The defaults, such as the page sizes |
| `resources/js/components/data-table/` | The Vue components |
| `resources/js/composables/useDataTable.ts` | The table's state, and its visits |
| `resources/js/lib/data-table*.ts`, `resources/js/types/data-table.ts` | Query string, formats and types |

The files are yours from then on: change them as you like. Your own tables go in `app/Tables/`.

## A table

```php
// app/Tables/ProductsTable.php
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
        return Product::query();
    }

    public function columns(): array
    {
        return [
            Column::text('name')->sortable()->searchable()->filterable(),
            Column::text('category.name')->label('Category')->sortable()->filterable(),
            Column::option('status', ProductStatus::class)->sortable()->filterable()->faceted(),
            Column::number('price')->sortable()->filterable()->faceted(),
            Column::date('released_on')->label('Released')->sortable()->filterable()->faceted(),
        ];
    }
}
```

```php
// routes/web.php
use App\Tables\ProductsTable;
use Inertia\Inertia;

Route::get('/products', fn () => Inertia::render('Products', [
    'products' => ProductsTable::make(),
]))->middleware(['auth', 'verified']);
```

The starter kit's layout shows the user, so its pages need one logged in.

Only the declared columns reach the response. Columns may come from to-one and to-many relations (`category.name`, `tags.name`) and from aliases of the query's select (`->computed()`, for `withCount` and the like).

## A page

`resources/js/pages/Products.vue`:

```vue
<script setup lang="ts">
import DataTable from '@/components/data-table/DataTable.vue';
import DataTableDateFilter from '@/components/data-table/DataTableDateFilter.vue';
import DataTableFacetedFilter from '@/components/data-table/DataTableFacetedFilter.vue';
import DataTableRangeFilter from '@/components/data-table/DataTableRangeFilter.vue';
import DataTableSearch from '@/components/data-table/DataTableSearch.vue';
import DataTableSortMenu from '@/components/data-table/DataTableSortMenu.vue';
import DataTableToolbar from '@/components/data-table/DataTableToolbar.vue';
import DataTableViewOptions from '@/components/data-table/DataTableViewOptions.vue';
import { useDataTable } from '@/composables/useDataTable';
import type { DataTableResource } from '@/types/data-table';

const props = defineProps<{ products: DataTableResource }>();
const { table } = useDataTable(() => props.products, { only: ['products'] });
</script>

<template>
    <div class="p-4">
        <DataTable :table="table" aria-label="Products">
            <DataTableToolbar :table="table">
                <DataTableSearch :table="table" placeholder="Search products…" />
                <DataTableFacetedFilter :table="table" column="status" />
                <DataTableRangeFilter :table="table" column="price" />
                <DataTableDateFilter :table="table" column="released_on" />
                <template #actions>
                    <DataTableSortMenu :table="table" />
                    <DataTableViewOptions :table="table" />
                </template>
            </DataTableToolbar>
        </DataTable>
    </div>
</template>
```

You place each filter and name its column. A filter the server does not allow renders nothing and says why in the console.

## Your own cells and actions

Everything below goes inside `<DataTable>`, as slots. Without them, the table has no actions and no checkboxes, and each cell is formatted by its column's type. The examples use:

```ts
import { Link, router } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import type { DataTableResource, DataTableRow } from '@/types/data-table';

const currency = new Intl.NumberFormat('en', { style: 'currency', currency: 'USD' });
```

**A cell**, with `#cell-<column>`. A cell without a value is blank by default; here it shows a dash:

```vue
<template #cell-price="{ value }">
    <span v-if="typeof value === 'number'">{{ currency.format(value) }}</span>
    <span v-else class="text-muted-foreground">—</span>
</template>
```

A column of a relation needs the dynamic form: ``#[`cell-category.name`]``. Headers have a slot too: `#header-<column>`.

**Actions of one row**, in a "⋯" menu at the end of the row. Each item can be a link or run something:

```vue
<template #row-actions="{ row }">
    <DropdownMenuItem as-child>
        <Link :href="`/products/${row.id}/edit`">Edit</Link>
    </DropdownMenuItem>
    <DropdownMenuItem variant="destructive" @select="askToDelete([row])">Delete</DropdownMenuItem>
</template>
```

**Actions of several rows**. This slot adds the checkboxes, and a bar with your buttons that shows while rows are selected:

```vue
<template #selection-actions="{ rows, clear }">
    <Button size="sm" variant="outline" @click="archive(rows, clear)">Archive</Button>
    <Button size="sm" variant="destructive" @click="askToDelete(rows)">Delete</Button>
</template>
```

```ts
function archive(rows: DataTableRow[], clear: () => void) {
    router.patch(
        '/products/archive',
        { ids: rows.map((row) => row.id as number) },
        { preserveScroll: true, onSuccess: clear },
    );
}
```

`clear` unselects the rows; the ones that leave the page are unselected on their own. The routes are yours: validate the ids and authorize each row there, since hiding a button protects nothing. `askToDelete` is yours too: `demo-src/resources/js/pages/Products.vue` has it, with a confirmation dialog.

## What it includes

- Pagination with a choice of page sizes.
- Sorting by several columns, from the headers or a sort menu.
- A global search over the searchable columns.
- Filters by column type: text, options and booleans with counts, number ranges with a slider, ranges of days from a calendar. Any filter can also keep or drop the rows without a value.
- Facets: counts per option and the bounds of numbers and days, under the current search and the other filters.
- Hiding columns, remembered in the browser.
- A menu of actions per row, with the items you write: links, requests, dialogs.
- Checkboxes to select rows of the page, with a bar for the actions you write.
- Dates that never move a day, and datetimes shown in the table's time zone.

## Documentation

- [docs/backend.md](docs/backend.md): tables, columns, the query string and the response.
- [docs/frontend.md](docs/frontend.md): the composable, the components and the demo.
- [docs/considerations.md](docs/considerations.md): time zones, limits and the decisions behind them.

## Development

`composer ci:check` runs Pint, PHPStan, the Pest suite (also against MySQL and Postgres, see `compose.yaml`) and then checks the demo app: `bin/demo setup` builds it once, `bin/demo serve` opens it at `/products`.

## Credits

The look of the Vue components is inspired by [tablecn](https://github.com/sadmann7/tablecn) by sadmann7. The code is written for this kit.

## License

[MIT](LICENSE)
