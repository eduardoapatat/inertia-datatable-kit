<script setup lang="ts" generic="TRow extends DataTableRow">
import {
    ChevronLeft,
    ChevronRight,
    ChevronsLeft,
    ChevronsRight,
} from '@lucide/vue';
import { computed, useId } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectGroup,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { useDataTable } from '@/composables/useDataTable';
import { defaultLocale } from '@/lib/data-table-format';
import type { DataTableRow } from '@/types/data-table';

const props = defineProps<{
    table: ReturnType<typeof useDataTable<TRow>>['table'];
}>();

const labelId = useId();
const server = computed(() => props.table.options.meta?.server?.value);
const pageSize = computed(() => server.value?.per_page ?? 10);
const pageCount = computed(() => Math.max(props.table.getPageCount(), 1));

// The current size stays choosable when the URL asked for one the table does not list.
const sizes = computed(() => {
    const options = server.value?.per_page_options ?? [];

    return options.includes(pageSize.value)
        ? options
        : [...options, pageSize.value].sort((a, b) => a - b);
});

const status = computed(() => {
    const meta = server.value;

    if (!meta || meta.from === null || meta.to === null || meta.total === 0) {
        return 'No rows';
    }

    const number = new Intl.NumberFormat(defaultLocale());

    return `Showing ${number.format(meta.from)}–${number.format(meta.to)} of ${number.format(meta.total)}`;
});
</script>

<template>
    <div
        data-slot="data-table-pagination"
        class="flex w-full flex-col-reverse items-center justify-between gap-4 overflow-auto p-1 sm:flex-row sm:gap-8"
    >
        <div class="flex-1 text-sm whitespace-nowrap text-muted-foreground">
            {{ status }}
        </div>
        <div
            class="flex flex-col-reverse items-center gap-4 sm:flex-row sm:gap-6 lg:gap-8"
        >
            <div class="flex items-center gap-2">
                <p :id="labelId" class="text-sm font-medium whitespace-nowrap">
                    Rows per page
                </p>
                <Select
                    :model-value="String(pageSize)"
                    @update:model-value="
                        (value) => table.setPageSize(Number(value))
                    "
                >
                    <SelectTrigger
                        size="sm"
                        class="w-18"
                        :aria-labelledby="labelId"
                    >
                        <SelectValue :placeholder="String(pageSize)" />
                    </SelectTrigger>
                    <SelectContent side="top">
                        <SelectGroup>
                            <SelectItem
                                v-for="size in sizes"
                                :key="size"
                                :value="String(size)"
                            >
                                {{ size }}
                            </SelectItem>
                        </SelectGroup>
                    </SelectContent>
                </Select>
            </div>
            <div class="flex items-center justify-center text-sm font-medium">
                Page {{ table.atoms.pagination.get().pageIndex + 1 }} of
                {{ pageCount }}
            </div>
            <div class="flex items-center gap-2">
                <Button
                    aria-label="Go to first page"
                    variant="outline"
                    size="icon"
                    class="hidden size-8 lg:flex"
                    :disabled="!table.getCanPreviousPage()"
                    @click="table.setPageIndex(0)"
                >
                    <ChevronsLeft />
                </Button>
                <Button
                    aria-label="Go to previous page"
                    variant="outline"
                    size="icon"
                    class="size-8"
                    :disabled="!table.getCanPreviousPage()"
                    @click="table.previousPage()"
                >
                    <ChevronLeft />
                </Button>
                <Button
                    aria-label="Go to next page"
                    variant="outline"
                    size="icon"
                    class="size-8"
                    :disabled="!table.getCanNextPage()"
                    @click="table.nextPage()"
                >
                    <ChevronRight />
                </Button>
                <Button
                    aria-label="Go to last page"
                    variant="outline"
                    size="icon"
                    class="hidden size-8 lg:flex"
                    :disabled="!table.getCanNextPage()"
                    @click="table.setPageIndex(pageCount - 1)"
                >
                    <ChevronsRight />
                </Button>
            </div>
        </div>
    </div>
</template>
