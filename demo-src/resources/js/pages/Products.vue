<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { useDataTable } from '@/composables/useDataTable';
import type { DataTableResource } from '@/types/data-table';

const props = defineProps<{
    products: DataTableResource;
}>();

// The table's components come in the next stages: for now, a few controls over the composable.
const { table, meta } = useDataTable(() => props.products, {
    only: ['products'],
});
</script>

<template>
    <Head title="Products" />
    <main class="space-y-4 p-6">
        <div class="flex flex-wrap gap-2">
            <Button variant="outline" @click="table.previousPage()">
                Previous page
            </Button>
            <Button variant="outline" @click="table.nextPage()">
                Next page
            </Button>
            <Button
                variant="outline"
                @click="table.setSorting([{ id: 'price', desc: true }])"
            >
                Most expensive
            </Button>
            <Button
                variant="outline"
                @click="
                    table
                        .getColumn('status')
                        ?.setFilterValue({ value: ['draft'] })
                "
            >
                Only drafts
            </Button>
            <Button variant="outline" @click="table.reset()">Reset</Button>
        </div>
        <p data-test="state">
            Page {{ meta.current_page }} of {{ table.getPageCount() }} ·
            {{ meta.total }} products · {{ table.getRowModel().rows.length }}
            rows
        </p>
        <ul class="text-sm">
            <li v-for="row in table.getRowModel().rows" :key="row.id">
                {{ row.getValue('name') }} · {{ row.getValue('status') }} ·
                {{ row.getValue('price') }}
            </li>
        </ul>
    </main>
</template>
