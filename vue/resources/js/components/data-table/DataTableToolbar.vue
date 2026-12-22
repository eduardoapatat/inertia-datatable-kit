<script setup lang="ts" generic="TRow extends DataTableRow">
import { X } from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import type { useDataTable } from '@/composables/useDataTable';
import type { DataTableRow } from '@/types/data-table';

const props = defineProps<{
    table: ReturnType<typeof useDataTable<TRow>>['table'];
}>();

const filtered = computed(
    () =>
        props.table.atoms.globalFilter.get() !== '' ||
        props.table.atoms.columnFilters.get().length > 0,
);
</script>

<template>
    <div
        data-slot="data-table-toolbar"
        class="flex w-full flex-wrap items-start justify-between gap-2 p-1"
    >
        <div
            class="flex min-w-[min(100%,24rem)] flex-1 flex-wrap items-center gap-2"
        >
            <slot />
            <Button
                v-if="filtered"
                aria-label="Reset filters"
                variant="outline"
                size="sm"
                @click="table.options.meta?.resetFilters?.()"
            >
                <X />
                Reset
            </Button>
        </div>
        <div class="ms-auto flex items-center gap-2">
            <slot name="actions" />
        </div>
    </div>
</template>
