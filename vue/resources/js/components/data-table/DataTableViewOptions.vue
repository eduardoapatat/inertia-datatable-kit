<script setup lang="ts" generic="TRow extends DataTableRow">
import { Check, Settings2 } from '@lucide/vue';
import { computed } from 'vue';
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
import type { useDataTable } from '@/composables/useDataTable';
import type { DataTableRow } from '@/types/data-table';

const props = defineProps<{
    table: ReturnType<typeof useDataTable<TRow>>['table'];
}>();

const columns = computed(() =>
    props.table
        .getAllLeafColumns()
        .filter((column) => column.getCanHide())
        .map((column) => ({
            column,
            label: column.columnDef.meta?.column?.label ?? column.id,
        })),
);
</script>

<template>
    <Popover>
        <PopoverTrigger as-child>
            <Button
                aria-label="Toggle columns"
                variant="outline"
                size="sm"
                class="h-8"
            >
                <Settings2 class="text-muted-foreground" />
                View
            </Button>
        </PopoverTrigger>
        <PopoverContent align="end" class="w-44 p-0">
            <Command>
                <CommandInput placeholder="Search columns…" />
                <CommandList>
                    <CommandEmpty>No columns found.</CommandEmpty>
                    <CommandGroup>
                        <CommandItem
                            v-for="item in columns"
                            :key="item.column.id"
                            :value="item.label"
                            @select="item.column.toggleVisibility()"
                        >
                            <span class="truncate">{{ item.label }}</span>
                            <Check
                                data-slot="data-table-view-check"
                                :data-visible="item.column.getIsVisible()"
                                class="ms-auto size-4 shrink-0"
                                :class="
                                    item.column.getIsVisible()
                                        ? 'opacity-100'
                                        : 'opacity-0'
                                "
                            />
                        </CommandItem>
                    </CommandGroup>
                </CommandList>
            </Command>
        </PopoverContent>
    </Popover>
</template>
