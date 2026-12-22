<script setup lang="ts" generic="TRow extends DataTableRow">
import type { Column } from '@tanstack/vue-table';
import DataTableCell from '@/components/data-table/DataTableCell.vue';
import DataTableColumnHeader from '@/components/data-table/DataTableColumnHeader.vue';
import DataTablePagination from '@/components/data-table/DataTablePagination.vue';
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

const { table } = defineProps<{
    table: ReturnType<typeof useDataTable<TRow>>['table'];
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
                            v-for="row in table.getRowModel().rows"
                            :key="row.id"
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
                        </TableRow>
                    </template>
                    <TableRow v-else>
                        <TableCell
                            :colspan="table.getVisibleLeafColumns().length || 1"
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
