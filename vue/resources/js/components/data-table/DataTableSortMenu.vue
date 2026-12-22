<script setup lang="ts" generic="TRow extends DataTableRow">
import { ArrowDownUp, ChevronsUpDown, Trash2 } from '@lucide/vue';
import { computed, useId } from 'vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Command,
    CommandEmpty,
    CommandGroup,
    CommandInput,
    CommandItem,
    CommandList,
} from '@/components/ui/command';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { useDataTable } from '@/composables/useDataTable';
import { addSort, removeSort, updateSort } from '@/lib/data-table';
import type { DataTableRow, DataTableSortItem } from '@/types/data-table';

const props = defineProps<{
    table: ReturnType<typeof useDataTable<TRow>>['table'];
}>();

const titleId = useId();
const sorting = computed(() => props.table.atoms.sorting.get());
const max = computed(
    () => props.table.options.meta?.server?.value.max_sorts ?? Infinity,
);

const sortable = computed(() =>
    props.table
        .getAllLeafColumns()
        .filter((column) => column.getCanSort())
        .map((column) => ({
            id: column.id,
            label: column.columnDef.meta?.column?.label ?? column.id,
        })),
);

const label = (id: string) =>
    sortable.value.find((column) => column.id === id)?.label ?? id;

// The columns a sort may switch to: its own and the ones no other sort uses.
const choices = (id: string) =>
    sortable.value.filter(
        (column) =>
            column.id === id ||
            sorting.value.every((item) => item.id !== column.id),
    );

const canAdd = computed(
    () =>
        addSort(
            sorting.value,
            sortable.value.map((column) => column.id),
            max.value,
        ) !== sorting.value,
);

function set(next: DataTableSortItem[]) {
    props.table.setSorting(next);
}
</script>

<template>
    <Popover>
        <PopoverTrigger as-child>
            <Button variant="outline" size="sm" aria-label="Sort" class="h-8">
                <ArrowDownUp class="text-muted-foreground" />
                Sort
                <Badge
                    v-if="sorting.length > 0"
                    variant="secondary"
                    class="h-[18.24px] rounded-[3.2px] px-[5.12px] font-mono text-[10.4px] font-normal"
                >
                    {{ sorting.length }}
                </Badge>
            </Button>
        </PopoverTrigger>
        <PopoverContent
            align="start"
            :aria-labelledby="titleId"
            class="flex w-full max-w-(--reka-popover-content-available-width) flex-col gap-3.5 p-4 sm:min-w-[380px]"
        >
            <div class="flex flex-col gap-1">
                <h4 :id="titleId" class="leading-none font-medium">
                    {{ sorting.length > 0 ? 'Sort by' : 'No sorting applied' }}
                </h4>
                <p
                    v-if="sorting.length === 0"
                    class="text-sm text-muted-foreground"
                >
                    Add sorting to organize your rows.
                </p>
            </div>
            <ul
                v-if="sorting.length > 0"
                class="flex max-h-75 flex-col gap-2 overflow-y-auto p-1"
            >
                <!-- Keyed by position: a row that changes its column stays, and so does the focus in it. -->
                <li
                    v-for="(item, index) in sorting"
                    :key="index"
                    data-slot="data-table-sort-item"
                    class="flex items-center gap-2"
                >
                    <Popover>
                        <PopoverTrigger as-child>
                            <Button
                                data-slot="data-table-sort-column"
                                variant="outline"
                                size="sm"
                                class="h-8 w-44 justify-between font-normal"
                            >
                                <span class="truncate">{{
                                    label(item.id)
                                }}</span>
                                <ChevronsUpDown class="opacity-50" />
                            </Button>
                        </PopoverTrigger>
                        <PopoverContent align="start" class="w-44 p-0">
                            <Command>
                                <CommandInput placeholder="Search columns…" />
                                <CommandList>
                                    <CommandEmpty
                                        >No columns found.</CommandEmpty
                                    >
                                    <CommandGroup>
                                        <CommandItem
                                            v-for="column in choices(item.id)"
                                            :key="column.id"
                                            :value="column.label"
                                            @select="
                                                set(
                                                    updateSort(
                                                        sorting,
                                                        item.id,
                                                        {
                                                            id: column.id,
                                                        },
                                                    ),
                                                )
                                            "
                                        >
                                            {{ column.label }}
                                        </CommandItem>
                                    </CommandGroup>
                                </CommandList>
                            </Command>
                        </PopoverContent>
                    </Popover>
                    <Select
                        :model-value="item.desc ? 'desc' : 'asc'"
                        @update:model-value="
                            (value) =>
                                set(
                                    updateSort(sorting, item.id, {
                                        desc: value === 'desc',
                                    }),
                                )
                        "
                    >
                        <SelectTrigger
                            size="sm"
                            class="w-24"
                            :aria-label="`Direction of ${label(item.id)}`"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="asc">Asc</SelectItem>
                            <SelectItem value="desc">Desc</SelectItem>
                        </SelectContent>
                    </Select>
                    <Button
                        aria-label="Remove sort"
                        variant="outline"
                        size="icon"
                        class="size-8 shrink-0"
                        @click="set(removeSort(sorting, item.id))"
                    >
                        <Trash2 />
                    </Button>
                </li>
            </ul>
            <div class="flex w-full items-center gap-2">
                <Button
                    size="sm"
                    class="h-8"
                    :disabled="!canAdd"
                    @click="
                        set(
                            addSort(
                                sorting,
                                sortable.map((column) => column.id),
                                max,
                            ),
                        )
                    "
                >
                    Add sort
                </Button>
                <Button
                    v-if="sorting.length > 0"
                    size="sm"
                    variant="outline"
                    class="h-8"
                    @click="set([])"
                >
                    Reset sorting
                </Button>
            </div>
        </PopoverContent>
    </Popover>
</template>
