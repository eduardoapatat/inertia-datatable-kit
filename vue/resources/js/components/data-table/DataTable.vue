<script setup lang="ts" generic="TRow extends DataTableRow">
import type { Column } from '@tanstack/vue-table';
import DataTableCell from '@/components/data-table/DataTableCell.vue';
import DataTableColumnHeader from '@/components/data-table/DataTableColumnHeader.vue';
import DataTablePagination from '@/components/data-table/DataTablePagination.vue';
import DataTableRowActions from '@/components/data-table/DataTableRowActions.vue';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type {
    DataTableFeatures,
    useDataTable,
} from '@/composables/useDataTable';
import type { DataTableRow } from '@/types/data-table';

const { table, rowLabel } = defineProps<{
    table: ReturnType<typeof useDataTable<TRow>>['table'];
    /** What a row is called in its actions button's accessible name. */
    rowLabel?: (row: TRow) => string;
}>();

// Columns of numbers line up on the right, as in a spreadsheet.
function align(column: Column<DataTableFeatures, TRow, unknown>) {
    return column.columnDef.meta?.column?.type === 'number'
        ? 'text-right'
        : undefined;
}

// ARIA allows one sorted header at a time: the first sort's.
function ariaSort(column: Column<DataTableFeatures, TRow, unknown>) {
    const [first] = table.atoms.sorting.get();

    if (first?.id !== column.id) {
        return undefined;
    }

    return first.desc ? 'descending' : 'ascending';
}
</script>

<template>
    <div
        data-slot="data-table"
        class="flex w-full flex-col gap-2.5 overflow-auto"
        :aria-busy="table.options.meta?.loading?.value || undefined"
    >
        <slot />
        <div class="overflow-hidden rounded-md border">
            <Table v-bind="$attrs">
                <TableHeader>
                    <TableRow
                        v-for="headerGroup in table.getHeaderGroups()"
                        :key="headerGroup.id"
                    >
                        <TableHead
                            v-for="header in headerGroup.headers"
                            :key="header.id"
                            :colspan="header.colSpan"
                            :class="align(header.column)"
                            :aria-sort="ariaSort(header.column)"
                        >
                            <slot
                                v-if="!header.isPlaceholder"
                                :name="`header-${header.column.id}`"
                                :column="header.column"
                            >
                                <DataTableColumnHeader
                                    :column="header.column"
                                />
                            </slot>
                        </TableHead>
                        <TableHead
                            v-if="$slots['row-actions']"
                            class="sticky end-0 w-12 bg-background"
                        >
                            <span class="sr-only">Actions</span>
                        </TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody
                    class="transition-opacity"
                    :class="{
                        'opacity-50': table.options.meta?.loading?.value,
                    }"
                >
                    <template v-if="table.getRowModel().rows.length > 0">
                        <TableRow
                            v-for="(row, index) in table.getRowModel().rows"
                            :key="row.id"
                            class="group/row"
                        >
                            <TableCell
                                v-for="cell in row.getVisibleCells()"
                                :key="cell.id"
                                class="max-w-80"
                                :class="align(cell.column)"
                            >
                                <slot
                                    :name="`cell-${cell.column.id}`"
                                    :value="cell.getValue()"
                                    :row="row.original"
                                    :column="cell.column"
                                >
                                    <DataTableCell
                                        v-if="
                                            cell.column.columnDef.meta?.column
                                        "
                                        :column="
                                            cell.column.columnDef.meta.column
                                        "
                                        :value="cell.getValue()"
                                        :time-zone="
                                            table.options.meta?.server?.value
                                                .timezone
                                        "
                                    />
                                </slot>
                            </TableCell>
                            <!-- Opaque, in the row's hover color too: the other cells scroll under it. -->
                            <TableCell
                                v-if="$slots['row-actions']"
                                class="sticky end-0 w-12 bg-background py-0 transition-colors group-hover/row:bg-[color-mix(in_oklab,var(--muted)_50%,var(--background))]"
                            >
                                <DataTableRowActions
                                    :label="`Open actions for ${rowLabel?.(row.original) ?? `row ${index + 1}`}`"
                                >
                                    <slot
                                        name="row-actions"
                                        :row="row.original"
                                    />
                                </DataTableRowActions>
                            </TableCell>
                        </TableRow>
                    </template>
                    <TableRow v-else>
                        <TableCell
                            :colspan="
                                table.getVisibleLeafColumns().length +
                                    ($slots['row-actions'] ? 1 : 0) || 1
                            "
                            class="h-24 text-center"
                        >
                            <slot name="empty">No results.</slot>
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </div>
        <DataTablePagination :table="table" />
    </div>
</template>
