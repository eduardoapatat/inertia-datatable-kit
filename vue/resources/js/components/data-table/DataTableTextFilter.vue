<script setup lang="ts" generic="TRow extends DataTableRow">
import { computed } from 'vue';
import { Input } from '@/components/ui/input';
import type { useDataTable } from '@/composables/useDataTable';
import { warnDataTable } from '@/lib/data-table';
import type { DataTableFilterState, DataTableRow } from '@/types/data-table';

const props = defineProps<{
    table: ReturnType<typeof useDataTable<TRow>>['table'];
    /** The column's id, as declared in PHP. */
    column: string;
    placeholder?: string;
}>();

// Not getColumn(): it logs its own warning for an unknown id.
const target = computed(() =>
    props.table.getAllLeafColumns().find((item) => item.id === props.column),
);

const problem = computed(() => {
    const column = target.value;

    if (!column) {
        return 'is not a column of this table';
    }

    if (column.columnDef.meta?.column?.type !== 'text') {
        return 'is not a text column';
    }

    return column.getCanFilter()
        ? null
        : 'is not filterable (->filterable() in PHP)';
});

if (problem.value) {
    warnDataTable(
        `DataTableTextFilter: "${props.column}" ${problem.value}, so it renders nothing.`,
    );
}

const value = computed(() => {
    const filter = target.value?.getFilterValue() as
        | DataTableFilterState
        | undefined;

    return typeof filter?.value === 'string' ? filter.value : '';
});

const label = computed(
    () =>
        props.placeholder ??
        `Filter ${target.value?.columnDef.meta?.column?.label ?? props.column}…`,
);

function write(text: string) {
    target.value?.setFilterValue(
        text.trim() === '' ? undefined : { value: text },
    );
}
</script>

<template>
    <Input
        v-if="!problem"
        :model-value="value"
        :placeholder="label"
        :aria-label="label"
        class="h-8 w-40 lg:w-56"
        @update:model-value="(text) => write(String(text))"
    />
</template>
