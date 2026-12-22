<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import DataTable from '@/components/data-table/DataTable.vue';
import DataTableDateFilter from '@/components/data-table/DataTableDateFilter.vue';
import DataTableFacetedFilter from '@/components/data-table/DataTableFacetedFilter.vue';
import DataTableRangeFilter from '@/components/data-table/DataTableRangeFilter.vue';
import DataTableSearch from '@/components/data-table/DataTableSearch.vue';
import DataTableSortMenu from '@/components/data-table/DataTableSortMenu.vue';
import DataTableTextFilter from '@/components/data-table/DataTableTextFilter.vue';
import DataTableToolbar from '@/components/data-table/DataTableToolbar.vue';
import DataTableViewOptions from '@/components/data-table/DataTableViewOptions.vue';
import { useDataTable } from '@/composables/useDataTable';
import type { DataTableResource } from '@/types/data-table';

const props = defineProps<{
    products: DataTableResource;
}>();

const { table } = useDataTable(() => props.products, {
    only: ['products'],
    hidden: ['published_at'],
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
            <DataTableToolbar :table="table">
                <DataTableSearch
                    :table="table"
                    placeholder="Search products…"
                />
                <DataTableTextFilter
                    :table="table"
                    column="sku"
                    placeholder="Filter SKU…"
                />
                <DataTableFacetedFilter :table="table" column="status" />
                <DataTableFacetedFilter :table="table" column="featured" />
                <DataTableFacetedFilter :table="table" column="tags.name" />
                <DataTableRangeFilter :table="table" column="price" />
                <DataTableRangeFilter :table="table" column="stock" />
                <DataTableDateFilter :table="table" column="released_on" />
                <DataTableDateFilter :table="table" column="published_at" />
                <template #actions>
                    <DataTableSortMenu :table="table" />
                    <DataTableViewOptions :table="table" />
                </template>
            </DataTableToolbar>
            <template #cell-price="{ value }">
                <span v-if="typeof value === 'number'" class="tabular-nums">
                    {{ currency.format(value) }}
                </span>
            </template>
        </DataTable>
    </div>
</template>
