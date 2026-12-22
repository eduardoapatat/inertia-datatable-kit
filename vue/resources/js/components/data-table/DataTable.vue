<script setup lang="ts" generic="TRow extends DataTableRow">
import { Check, Minus } from '@lucide/vue';
import type { Column, Row } from '@tanstack/vue-table';
import { computed, useTemplateRef } from 'vue';
import DataTableCell from '@/components/data-table/DataTableCell.vue';
import DataTableColumnHeader from '@/components/data-table/DataTableColumnHeader.vue';
import DataTablePagination from '@/components/data-table/DataTablePagination.vue';
import DataTableRowActions from '@/components/data-table/DataTableRowActions.vue';
import DataTableSelectionBar from '@/components/data-table/DataTableSelectionBar.vue';
import { Checkbox } from '@/components/ui/checkbox';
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
    /** What a row is called in the accessible names of its checkbox and actions button. */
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

function nameOf(row: Row<DataTableFeatures, TRow>, index: number) {
    return rowLabel?.(row.original) ?? `row ${index + 1}`;
}

const root = useTemplateRef<HTMLElement>('root');
const selected = computed(() =>
    table
        .getRowModel()
        .rows.filter((row) => row.getIsSelected())
        .map((row) => row.original),
);
const pageSelected = computed(() => {
    if (table.getIsAllPageRowsSelected()) {
        return true;
    }

    return selected.value.length > 0 ? 'indeterminate' : false;
});

// The checkbox's own event does not say whether shift was down, which selects a range.
function toggle(row: Row<DataTableFeatures, TRow>, event: MouseEvent) {
    row.getToggleSelectedHandler()({
        target: { checked: !row.getIsSelected() },
        shiftKey: event.shiftKey,
    });
}

function clearSelection() {
    // The bar goes away with the selection: the focus must not go with it.
    if (
        document.activeElement?.closest('[data-slot=data-table-selection-bar]')
    ) {
        root.value
            ?.querySelector<HTMLElement>('thead [role=checkbox]')
            ?.focus();
    }

    table.resetRowSelection(true);
}

function onEscape(event: KeyboardEvent) {
    if (!event.defaultPrevented && selected.value.length > 0) {
        event.preventDefault();
        clearSelection();
    }
}

// Opaque, in the row's hover and selected colors too: the other cells scroll under it.
const fixedCell =
    'sticky bg-background transition-colors group-hover/row:bg-[color-mix(in_oklab,var(--muted)_50%,var(--background))] group-data-[state=selected]/row:bg-muted';
</script>

<template>
    <div
        ref="root"
        data-slot="data-table"
        class="flex w-full flex-col gap-2.5 overflow-auto"
        :class="{
            // Room to scroll the pagination clear of the selection bar.
            'pb-16': $slots['selection-actions'] && selected.length > 0,
        }"
        :aria-busy="table.options.meta?.loading?.value || undefined"
    >
        <slot />
        <div class="overflow-hidden rounded-md border" @keydown.esc="onEscape">
            <Table v-bind="$attrs">
                <TableHeader>
                    <TableRow
                        v-for="headerGroup in table.getHeaderGroups()"
                        :key="headerGroup.id"
                    >
                        <TableHead
                            v-if="$slots['selection-actions']"
                            class="sticky start-0 w-10 bg-background pl-3 [&:has([role=checkbox])]:pr-2"
                        >
                            <Checkbox
                                aria-label="Select all rows on this page"
                                :model-value="pageSelected"
                                :disabled="
                                    table.getRowModel().rows.length === 0
                                "
                                @update:model-value="
                                    (value) =>
                                        table.toggleAllPageRowsSelected(
                                            value === true,
                                        )
                                "
                            >
                                <Minus
                                    v-if="pageSelected === 'indeterminate'"
                                    class="size-3.5"
                                />
                                <Check v-else class="size-3.5" />
                            </Checkbox>
                        </TableHead>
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
                            :data-state="
                                row.getIsSelected() ? 'selected' : undefined
                            "
                        >
                            <TableCell
                                v-if="$slots['selection-actions']"
                                class="start-0 w-10 pl-3 [&:has([role=checkbox])]:pr-2"
                                :class="fixedCell"
                            >
                                <Checkbox
                                    :aria-label="`Select ${nameOf(row, index)}`"
                                    :model-value="row.getIsSelected()"
                                    @click="toggle(row, $event)"
                                />
                            </TableCell>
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
                            <TableCell
                                v-if="$slots['row-actions']"
                                class="end-0 w-12 py-0"
                                :class="fixedCell"
                            >
                                <DataTableRowActions
                                    :label="`Open actions for ${nameOf(row, index)}`"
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
                                    ($slots['row-actions'] ? 1 : 0) +
                                    ($slots['selection-actions'] ? 1 : 0) || 1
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
        <template v-if="$slots['selection-actions']">
            <span role="status" class="sr-only">{{
                selected.length === 0
                    ? ''
                    : `${selected.length} ${selected.length === 1 ? 'row' : 'rows'} selected`
            }}</span>
            <DataTableSelectionBar
                v-if="selected.length > 0"
                :count="selected.length"
                @clear="clearSelection"
                @keydown.esc="onEscape"
            >
                <slot
                    name="selection-actions"
                    :rows="selected"
                    :clear="clearSelection"
                />
            </DataTableSelectionBar>
        </template>
    </div>
</template>
