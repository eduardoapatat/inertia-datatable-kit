<script setup lang="ts" generic="TRow extends DataTableRow">
import { computed } from 'vue';
import { Input } from '@/components/ui/input';
import type { useDataTable } from '@/composables/useDataTable';
import { warnDataTable } from '@/lib/data-table';
import type { DataTableRow } from '@/types/data-table';

const props = defineProps<{
    table: ReturnType<typeof useDataTable<TRow>>['table'];
    placeholder?: string;
}>();

// The server searches only its searchable columns: without one, ?search= does nothing.
const searchable = computed(
    () =>
        props.table.options.meta?.server?.value.columns.some(
            (column) => column.searchable,
        ) ?? false,
);

if (!searchable.value) {
    warnDataTable(
        'DataTableSearch: the table has no searchable column, so it renders nothing. Mark one with ->searchable() in PHP.',
    );
}

const label = computed(() => props.placeholder ?? 'Search…');
</script>

<template>
    <Input
        v-if="searchable"
        :model-value="String(table.atoms.globalFilter.get() ?? '')"
        :placeholder="label"
        :aria-label="label"
        class="h-8 w-40 lg:w-56"
        @update:model-value="(value) => table.setGlobalFilter(String(value))"
    />
</template>
