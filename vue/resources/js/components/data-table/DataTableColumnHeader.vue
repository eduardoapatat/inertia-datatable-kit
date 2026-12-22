<script setup lang="ts" generic="TRow extends DataTableRow">
import { ChevronDown, ChevronsUpDown, ChevronUp, EyeOff } from '@lucide/vue';
import type { Column } from '@tanstack/vue-table';
import { computed } from 'vue';
import {
    DropdownMenu,
    DropdownMenuCheckboxItem,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import type { DataTableFeatures } from '@/composables/useDataTable';
import { sortBy } from '@/lib/data-table';
import type { DataTableRow } from '@/types/data-table';

const props = defineProps<{
    column: Column<DataTableFeatures, TRow, unknown>;
    /** Replaces the column's label from the server. */
    label?: string;
}>();

const text = computed(
    () =>
        props.label ??
        props.column.columnDef.meta?.column?.label ??
        props.column.id,
);

const direction = computed(() => props.column.getIsSorted() || 'none');

// Numbers sit on the right: the button's padding hangs out on that side instead.
const edge = computed(() =>
    props.column.columnDef.meta?.column?.type === 'number' ? '-me-2' : '-ms-2',
);

function choose(desc: boolean) {
    props.column.table.setSorting((sorting) =>
        sortBy(sorting, props.column.id, desc),
    );
}
</script>

<template>
    <DropdownMenu v-if="column.getCanSort() || column.getCanHide()">
        <DropdownMenuTrigger
            :data-direction="column.getCanSort() ? direction : undefined"
            :title="text"
            class="inline-flex h-8 items-center gap-1.5 rounded-md px-2 py-1.5 whitespace-nowrap hover:bg-accent focus:ring-1 focus:ring-ring focus:outline-none data-[state=open]:bg-accent [&_svg]:size-4 [&_svg]:shrink-0 [&_svg]:text-muted-foreground"
            :class="edge"
        >
            <span>{{ text }}</span>
            <template v-if="column.getCanSort()">
                <ChevronDown v-if="direction === 'desc'" aria-hidden="true" />
                <ChevronUp v-else-if="direction === 'asc'" aria-hidden="true" />
                <ChevronsUpDown v-else aria-hidden="true" />
            </template>
        </DropdownMenuTrigger>
        <!-- Sized like shadcn's nova menus (as in tablecn), with the check on the right. -->
        <DropdownMenuContent
            align="start"
            class="w-28 rounded-lg border-0 ring-1 ring-foreground/10"
        >
            <template v-if="column.getCanSort()">
                <DropdownMenuCheckboxItem
                    class="gap-1.5 rounded-md py-1 pr-8 pl-1.5 [&_svg]:text-muted-foreground [&>span:first-child]:right-2 [&>span:first-child]:left-auto"
                    :model-value="direction === 'asc'"
                    @select="choose(false)"
                >
                    <ChevronUp aria-hidden="true" />
                    Asc
                </DropdownMenuCheckboxItem>
                <DropdownMenuCheckboxItem
                    class="gap-1.5 rounded-md py-1 pr-8 pl-1.5 [&_svg]:text-muted-foreground [&>span:first-child]:right-2 [&>span:first-child]:left-auto"
                    :model-value="direction === 'desc'"
                    @select="choose(true)"
                >
                    <ChevronDown aria-hidden="true" />
                    Desc
                </DropdownMenuCheckboxItem>
            </template>
            <template v-if="column.getCanHide()">
                <DropdownMenuSeparator v-if="column.getCanSort()" />
                <DropdownMenuItem
                    class="gap-1.5 rounded-md py-1 pr-8 pl-1.5 [&_svg]:text-muted-foreground"
                    @select="column.toggleVisibility(false)"
                >
                    <EyeOff aria-hidden="true" />
                    Hide
                </DropdownMenuItem>
            </template>
        </DropdownMenuContent>
    </DropdownMenu>
    <div v-else class="whitespace-nowrap">{{ text }}</div>
</template>
