# Frontend and demo

How the Vue side of the kit is built and checked. The backend contract it reads is in [backend.md](backend.md).

## What the app needs

The kit's Vue files are copied onto an app made from the Laravel Vue starter kit: shadcn-vue on Reka UI, style `new-york`, Tailwind 4, Inertia 3. `shadcn-vue add` (see the [readme](../README.md#install)) installs them with what the starter kit lacks: `@tanstack/vue-table`, `@internationalized/date`, and the components table, popover, command, slider and range-calendar.

What it copies is listed in `registry.json`, at the root of the repository. It is written by `UPDATE_REGISTRY=1 composer test`, and `tests/php/RegistryTest.php` fails when a file, a component or a package is missing from it.

The kit's components only import from `@/components/ui/*` (plus Reka's `RangeCalendarRoot`, which the app's `RangeCalendar` does not let a header be put in), so they take the look of the app.

## The demo

`demo/` is a real app made from the starter kit with the kit copied in, the way a user would. It is never committed; `bin/demo` rebuilds it:

| Command | What it does |
|---|---|
| `bin/demo setup` | `laravel new demo --vue --pest`, the kit installed with the shadcn-vue CLI from the local `registry.json` (failing if a file does not arrive as it is), Pest's browser plugin with Playwright, then `sync` and a seeded database |
| `bin/demo sync` | Copies `laravel/`, `vue/`, `demo-src/` and `tests/js/` into `demo/`, and requires `routes/demo.php` from `routes/web.php` |
| `bin/demo check` | `sync`, a production build, the demo's own `composer ci:check` (`vp check`, `vue-tsc`, Pint, PHPStan level 7, Pest with browser tests) and Vitest over `tests/js/` |
| `bin/demo serve` | `sync`, a fresh seed and `composer run dev` |

`composer ci:check` in the kit ends with `bin/demo check`.

What the demo adds lives in `demo-src/`, with the destination paths: the `Product`, `Category` and `Tag` models, their migration, factories and seeder (500 products, every nullable column empty now and then), `app/Tables/ProductsTable.php`, the `/products` route behind `auth`, its page, and the browser tests in `tests/Feature/Browser/`.

To look at it: `bin/demo serve`, log in as `test@example.com` / `password` and open `/products`.

## The files

| File | What it is |
|---|---|
| `types/data-table.ts` | The contract as types: `DataTableResource<TRow>`, columns by type, filter values, facets |
| `lib/data-table.ts` | Pure functions: `stateFromMeta()` (meta → TanStack state), `queryFromState()` (state → `[key, value]` pairs in the kit's query string, defaults left out), `withTableQuery()` (the page URL with only this table's parameters replaced) |
| `composables/useDataTable.ts` | `useDataTable(() => props.products, { only: ['products'], name?, hidden? })`: a TanStack Table v9 in manual mode whose state comes from `meta`; every change is an Inertia visit. Returns `table`, `meta`, `resetFilters` and `loading` |
| `lib/data-table-format.ts` | `formatCell(column, value, locale?)`: how a cell shows a value by default, by column type |
| `components/data-table/DataTable.vue` | The table: headers, cells, the empty state and the pagination |
| `components/data-table/DataTableCell.vue` | The default cell |
| `components/data-table/DataTablePagination.vue` | Rows shown, rows per page (`meta.per_page_options`), page count and the four page buttons |
| `components/data-table/DataTableColumnHeader.vue` | A column's header: label, and a menu with Asc/Desc (sortable columns, with an arrow) and Hide |
| `components/data-table/DataTableToolbar.vue` | The row above the table: the filters the app places (left), Reset, and `#actions` (right) |
| `components/data-table/DataTableSearch.vue` | The global search (`search`) |
| `components/data-table/DataTableTextFilter.vue` | The text filter of one column (`filter[col]`) |
| `components/data-table/DataTableFacetedFilter.vue` | The checkbox filter of an option or boolean column, with facet counts |
| `components/data-table/DataTableDateFilter.vue` | The range of days of a date or datetime column, from a calendar |
| `components/data-table/DataTableRangeFilter.vue` | The min/max filter of a number column, with a slider between its facet bounds |
| `components/data-table/DataTableRowActions.vue` | The "⋯" menu of a row, drawn by `DataTable` for its `#row-actions` slot |
| `components/data-table/DataTableSelectionBar.vue` | The floating bar with the number of selected rows, drawn by `DataTable` for its `#selection-actions` slot |
| `components/data-table/DataTableEmptyOption.vue` | The "No value" check of the range filters, with its count |
| `components/data-table/DataTableSortMenu.vue` | The list of sorts: add, change column or direction, remove, reset |
| `components/data-table/DataTableViewOptions.vue` | "View": shows and hides columns, with a search |

How the composable behaves:
- Sorting, filtering, searching or changing the page size goes back to the first page.
- The search and text filters wait 300 ms after the last key (`debounceMs`); clearing them, and every other change, visits at once.
- What is typed shows at once (a local draft) and gives way to the server's state when the response arrives.
- `per_page` stays in the URL once chosen or when the URL had it; otherwise the table's default applies.
- Column visibility is local: no visit. `hidden: ['published_at']` hides columns until the user shows them. What the user chooses is kept in `localStorage` under `datatable:<path>:<name or "table">:hidden` (a JSON list of ids), per page and table, and wins over `hidden` from then on; unknown ids and broken values are ignored. To forget it: `localStorage.removeItem('datatable:/products:table:hidden')`.
- `loading` turns `true` when a visit has waited 200 ms for its response, and `false` when it ends: a quick response shows nothing, so the rows do not flicker. It is also in `table.options.meta.loading`.
- A filter's value in TanStack is `{ value, empty? }`, the filter of `meta.filters` without its id.
- Ids with a dot (`category.name`) are read as a key, not a path.
- `name` must match the table's `name()` in PHP: it prefixes the parameters, and the others on the page stay.

## Components

```vue
<script setup lang="ts">
const props = defineProps<{ products: DataTableResource }>();
const { table } = useDataTable(() => props.products, { only: ['products'] });
</script>

<template>
    <DataTable :table="table" aria-label="Products">
        <template #cell-price="{ value, row, column }">…</template>
        <template #header-price="{ column }">…</template>
        <template #[`cell-category.name`]="{ value }">…</template>
        <template #empty>Nothing here yet.</template>
        <DataTableToolbar :table="table">
            <DataTableSearch :table="table" placeholder="Search products…" />
            <DataTableTextFilter :table="table" column="sku" placeholder="Filter SKU…" />
            <DataTableFacetedFilter :table="table" column="status" />
            <DataTableRangeFilter :table="table" column="price" />
            <DataTableDateFilter :table="table" column="released_on" />
            <template #actions>
                <DataTableSortMenu :table="table" />
                <DataTableViewOptions :table="table" />
            </template>
        </DataTableToolbar>
    </DataTable>
</template>
```

- A slot per column replaces the default cell (`#cell-<id>`: `value`, `row` as the server sent it, and the TanStack `column`) or header (`#header-<id>`). An id with a dot needs the dynamic form, ``#[`cell-category.name`]``: in `#cell-category.name` Vue would read `.name` as a modifier.
- Every header is a `DataTableColumnHeader`: a button with the label and a menu. A sortable column gets an arrow and Asc and Desc; every column gets Hide. The column chosen last goes first in the sort, ahead of the earlier ones (`sort=name,-price`); choosing its active direction again removes it. The backend keeps the first `max_sorts` (3). `aria-sort` goes on the first sort's header only.
- A `#header-<id>` slot can keep the menu with another label: `<DataTableColumnHeader :column="column" label="Cost" />`.
- `#row-actions="{ row }"` adds a last column with a "⋯" menu per row, fixed to the end while the table scrolls sideways. The app writes the items: a link, a request, or something that opens a dialog. It is not a column of the table, so View and Sort do not list it. `:row-label="(row) => row.name"` names each button for screen readers ("Open actions for Desk"; without it, "Open actions for row 3").

  ```vue
  <template #row-actions="{ row }">
      <DropdownMenuItem as-child>
          <Link :href="`/products/${row.id}/edit`">Edit</Link>
      </DropdownMenuItem>
      <DropdownMenuItem variant="destructive" @select="askToDelete(row)">Delete</DropdownMenuItem>
  </template>
  ```

  Keep one dialog outside the table and open it with the chosen row, as `demo-src/resources/js/pages/Products.vue` does: a dialog inside the menu goes away with it. That page also gives the focus back to the row's button when the dialog closes, since the item that opened it is gone. `row` holds only the declared columns and the row key. Leaving an item out does not protect anything: the route needs its own authorization. In dark mode the starter kit's `--destructive` is made for backgrounds and hard to read as text (1.97:1), so that page gives its Delete item a readable red; with shadcn's current value (`oklch(0.704 0.191 22.216)`) `variant="destructive"` is enough.
- `#selection-actions="{ rows, clear }"` turns row selection on: a first column of checkboxes, fixed to the start, with one in the header for the whole page, and a floating bar ("3 selected", a button to clear) that shows while rows are selected and holds what the app writes in the slot. Shift + click selects a range; Escape in the table or the bar clears it. `rows` are the selected rows as the server sent them; `clear()` unselects them. `row-label` names the checkboxes too ("Select Desk").

  ```vue
  <template #selection-actions="{ rows }">
      <Button variant="destructive" size="sm" @click="askToDelete(rows)">Delete</Button>
  </template>
  ```

  Only rows on the page can be selected: one that leaves it (another page, a filter, a deletion) is unselected and does not come back selected, so an action never reaches a row nobody sees. The selection makes no visit and is not in the URL. The route that takes the keys must validate the list and authorize each row; `destroyMany` in `demo-src/app/Http/Controllers/ProductController.php` ignores the ones already gone. The bar is fixed to the bottom of the window: two tables with a selection at once would overlap theirs.
- Query strings leave commas readable (`sort=-price,name`): a comma never splits a value, lists repeat their key.
- The default slot goes above the table (the toolbar's place).
- Nothing is generated per column: the app places each filter and names its column. A component checks with the table whether the server allows it (a searchable column for the search; a filterable text column for a text filter). If not, it renders nothing and warns in development (`[DataTable] …` in the console), with the reason.
- Search and text filters wait 300 ms after the last key and visit at once when cleared. Reset (shown with a search or a filter) clears both in one visit: `resetFilters()`, returned by the composable and in `table.options.meta`.
- `DataTableFacetedFilter` (props `column` and an optional `title`) lists an option column's options in declared order, or Yes and No for a boolean, with each count from `meta.facets` when the column is `->faceted()`. "No value" (`[empty]=true`) shows when its facet counts rows, or while it is selected. Each check visits at once; options are sent in declared order.
- A boolean's checks map onto its filter: Yes `true`, No `false`, Yes + No `[empty]=false` (rows with a value), Yes + No value `true` with `[empty]=true`, all three no filter.
- `DataTableRangeFilter` (props `column` and an optional `title`) takes a number column's Min and Max (`[gte]`/`[lte]`); a bound left empty is open, and reversed bounds swap. With `->faceted()` its facet's `{min, max}` become the inputs' hints and the ends of a slider; without it, only the inputs show. Typing waits like a text filter; the slider writes once, on release. "No value" (`[empty]=true`) shows when the facet counts rows without a value (`empty`), or while it is on: alone it keeps only those rows, next to a range it adds them; it visits at once, even with a range being typed. The button reads "≥ 10, No value". An `[empty]=false` from the URL is kept; it has no control.
- `DataTableDateFilter` (props `column` and an optional `title`) picks a range of whole days in a one-month calendar, with month and year pickers (years: the facet's when faceted, else a century back and ten ahead) (`[gte]`/`[lte]` as `YYYY-MM-DD`; one day is the same start and end). It filters once both ends are chosen, and opens on the filter's start, else the facet's latest day, else today. "No value" works as in the number filter, under the calendar. Days are shown in UTC so they never move; a datetime column's days are the table's `timezone()`, the zone its cells show.
- `DataTableViewOptions` (in `#actions`, next to Sort) lists every column with a check on the visible ones; choosing one hides or shows it. Reset does not touch visibility: it is not a filter.
- While `loading`, `DataTable` sets `aria-busy="true"` and dims the rows (`opacity-50`).
- The sort menu adds the first sortable column not in use, at the end, up to `meta.max_sorts`. It does not reorder: remove and add again. Its rows are keyed by position, so changing a row's column keeps the menu open.
- The components read the server's meta from `table.options.meta.server`, which the composable fills: they only need `table`.
- The UI texts are fixed English inside the components, for now.

Default display by type (`formatCell`):

| Type | Shows |
|---|---|
| text | as it is, truncated with a `title` |
| number | `Intl.NumberFormat`, right-aligned |
| boolean | a check or a dash, with "Yes"/"No" for screen readers |
| option | the label of the declared option (an unknown value as it is); to-many columns as badges |
| date | `dateStyle: 'medium'` in UTC: a day never moves to the day before or after |
| datetime | date and time in the table's time zone (`meta.timezone`); the browser's if it does not know that zone |
| empty (`null`, `''`, `[]`) | nothing |

The locale is `<html lang>` (Laravel writes `app.locale` there), else the browser's.

## Tests

- `tests/js/data-table.test.ts`: the query string of each filter type, `empty`, the prefix, the URL, and the contract: for every case in `tests/js/fixtures/contract.json`, `queryFromState(stateFromMeta(meta))` writes back the canonical query that produced that meta. The PHP test `FrontendContractTest` keeps that file in step with the backend (`UPDATE_CONTRACT=1 composer test` regenerates it).
- `tests/js/data-table-format.test.ts`: each type, in `America/Santiago` (the file sets `TZ`; `bin/demo check` too), so a date that moves a day fails.
- `tests/js/data-table-components.test.ts`: the components mounted with `@vue/test-utils` in `happy-dom` (devDependencies of the demo only): headers, cells, hidden columns, the empty state, the slots, and the pagination's visits.
- `tests/js/use-data-table.test.ts`: the composable with a fake Inertia router: the visits, their URL and options, the debounce, the drafts.
- `demo-src/tests/Feature/Browser/`: formatted cells, paging, rows per page and the empty state in a real browser against the demo.

## Tooling

The files follow the current starter kit (Laravel 13): Vite+ (`vp check` runs oxfmt and oxlint with types; 4 spaces, single quotes, semicolons) and `vue-tsc`. Until August 2026 the starter kit used ESLint and Prettier (apps from the Laravel 12 days): nothing in `vue/` depends on Vite+, so those apps only reformat the files.

## Pitfalls

- `demo/` has its own `git init`: without it, Vite+ reads the kit's `.gitignore`, which ignores `demo/`, and finds no files to check.
- Playwright stays at 1.65.2: 1.66 exits as soon as its stdin closes, and Pest starts it with stdin closed (the browser tests then fail with "is not running or has stopped unexpectedly").
- Pest's `assertNoJavaScriptErrors()` only sees uncaught errors. Vue catches errors thrown while rendering and prints them with `console.error`, which Pest does not collect: a page can fail inside the layout and still pass. Check the console in a real browser too.
- The URL after a visit is the server's: Inertia's Laravel adapter answers with the URL Symfony normalizes (keys sorted, lists as `filter[status][0]=draft`). The backend reads both forms; compare parsed queries in tests, not strings.
- TanStack's Vue adapter applies a state change on the next tick: in tests, `await nextTick()` before reading `table.atoms`.
- `bin/demo fmt` formats the kit's `.ts` and `.vue` with the demo's oxfmt and copies them back; the contract fixture is only formatted in the demo copy.
- The browser tests load the built assets (`public/build`), not Vite's dev server: `bin/demo check` builds first; when running Pest alone, `pnpm exec vp build` before.
- Reka's `Select` opens on `pointerdown`, not `click`, and renders its list in a portal on `<body>`: in component tests trigger `pointerdown` and query `document`.
- `tests/js/` is not in the demo's `tsconfig`: `vue-tsc` does not check the tests, and the type-aware lint can read some of their types as `any`.
- Reka's dropdown menu opens on `click` (its `Select` on `pointerdown`).
- The look follows tablecn, which uses shadcn's `base-nova` style; the starter kit ships shadcn-vue `new-york`. The kit keeps the app's `ui/` components untouched and adjusts details in its own components (the header menu's check goes on the right, as in tablecn).
- Reka's range calendar closes a range on the day under the pointer: in component tests, send `mouseenter` to the end day before clicking it.
- Reka's popover renders its content a moment after the click: in component tests wait for it (`vi.waitFor`), never with a fixed delay. Mount with `enableAutoUnmount(afterEach)`: an open menu left from one test catches the next one's clicks.
- Every page but `Welcome` gets the starter kit's `AppLayout`, which reads the signed-in user: a page without `auth` breaks it.
