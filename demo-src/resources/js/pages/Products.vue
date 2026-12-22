<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Pencil, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import ProductController from '@/actions/App/Http/Controllers/ProductController';
import DataTable from '@/components/data-table/DataTable.vue';
import DataTableDateFilter from '@/components/data-table/DataTableDateFilter.vue';
import DataTableFacetedFilter from '@/components/data-table/DataTableFacetedFilter.vue';
import DataTableRangeFilter from '@/components/data-table/DataTableRangeFilter.vue';
import DataTableSearch from '@/components/data-table/DataTableSearch.vue';
import DataTableSortMenu from '@/components/data-table/DataTableSortMenu.vue';
import DataTableTextFilter from '@/components/data-table/DataTableTextFilter.vue';
import DataTableToolbar from '@/components/data-table/DataTableToolbar.vue';
import DataTableViewOptions from '@/components/data-table/DataTableViewOptions.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { useDataTable } from '@/composables/useDataTable';
import type { DataTableResource, DataTableRow } from '@/types/data-table';

interface ProductRow extends DataTableRow {
    id: number;
    name: string;
}

const props = defineProps<{
    products: DataTableResource<ProductRow>;
}>();

const { table } = useDataTable(() => props.products, {
    only: ['products'],
    hidden: ['published_at'],
});

const currency = new Intl.NumberFormat(undefined, {
    style: 'currency',
    currency: 'USD',
});

// One dialog for one or several products. They stay while it closes, so its text does not vanish.
const confirming = ref(false);
const deleting = ref(false);
const chosen = ref<ProductRow[]>([]);
const what = computed(() =>
    chosen.value.length === 1
        ? chosen.value[0].name
        : `${chosen.value.length} products`,
);

// What gets the focus back: a menu's item is gone when the dialog closes, its button is not.
let opener: HTMLElement | null = null;

function askToDelete(rows: ProductRow[]) {
    // The item chosen holds the focus until the menu closes.
    const menu = document.activeElement?.closest('[role=menu]');

    opener = menu
        ? document.getElementById(menu.getAttribute('aria-labelledby') ?? '')
        : (document.activeElement as HTMLElement | null);
    chosen.value = rows;
    confirming.value = true;
}

function focusOpener(event: Event) {
    if (opener?.isConnected) {
        event.preventDefault();
        opener.focus();
    }
}

function destroy() {
    const ids = chosen.value.map((product) => product.id);
    const route =
        ids.length === 1
            ? ProductController.destroy(ids[0])
            : ProductController.destroyMany();

    router.delete(route.url, {
        data: ids.length === 1 ? {} : { ids },
        preserveScroll: true,
        onStart: () => (deleting.value = true),
        onSuccess: () => (confirming.value = false),
        onFinish: () => (deleting.value = false),
    });
}
</script>

<template>
    <Head title="Products" />
    <div class="p-4">
        <DataTable
            :table="table"
            :row-label="(row) => row.name"
            aria-label="Products"
        >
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
                <span v-else class="text-muted-foreground">—</span>
            </template>
            <template #row-actions="{ row }">
                <DropdownMenuItem as-child>
                    <Link :href="ProductController.edit(row.id)">
                        <Pencil />
                        Edit
                    </Link>
                </DropdownMenuItem>
                <!-- The starter kit's dark --destructive is a background, too dark for text: its
                readable red here, and the colors of its Delete account button once focused. -->
                <DropdownMenuItem
                    variant="destructive"
                    class="dark:data-[variant=destructive]:text-destructive-foreground dark:data-[variant=destructive]:focus:bg-destructive/60 dark:data-[variant=destructive]:focus:text-white dark:data-[variant=destructive]:*:[svg]:!text-current"
                    @select="askToDelete([row])"
                >
                    <Trash2 />
                    Delete
                </DropdownMenuItem>
            </template>
            <template #selection-actions="{ rows }">
                <Button
                    variant="destructive"
                    size="sm"
                    @click="askToDelete(rows)"
                >
                    <Trash2 />
                    Delete
                </Button>
            </template>
        </DataTable>
        <Dialog v-model:open="confirming">
            <DialogContent @close-auto-focus="focusOpener">
                <DialogHeader>
                    <DialogTitle>Delete {{ what }}?</DialogTitle>
                    <DialogDescription>
                        This cannot be undone.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <DialogClose as-child>
                        <Button variant="outline">Cancel</Button>
                    </DialogClose>
                    <Button
                        variant="destructive"
                        :disabled="deleting"
                        @click="destroy"
                    >
                        Delete
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
