<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import DataTable from '@/components/data-table/DataTable.vue';
import { useDataTable } from '@/composables/useDataTable';
import type { DataTableResource } from '@/types/data-table';

const props = defineProps<{
    products: DataTableResource;
}>();

const { table } = useDataTable(() => props.products, {
    only: ['products'],
});

const currency = new Intl.NumberFormat(undefined, {
    style: 'currency',
    currency: 'USD',
});
</script>

<template>
    <Head title="Products" />
    <div class="p-4">
        <DataTable :table="table" aria-label="Products">
            <template #cell-price="{ value }">
                <span v-if="typeof value === 'number'" class="tabular-nums">
                    {{ currency.format(value) }}
                </span>
            </template>
        </DataTable>
    </div>
</template>
