<script setup lang="ts" generic="TRow extends DataTableRow">
import { Check, CirclePlus, CircleX } from '@lucide/vue';
import { computed } from 'vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Command,
    CommandEmpty,
    CommandGroup,
    CommandInput,
    CommandItem,
    CommandList,
    CommandSeparator,
} from '@/components/ui/command';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { Separator } from '@/components/ui/separator';
import type { useDataTable } from '@/composables/useDataTable';
import {
    facetChoices,
    filterFromChoices,
    selectedChoices,
    warnDataTable,
} from '@/lib/data-table';
import type { DataTableFilterState, DataTableRow } from '@/types/data-table';

const props = defineProps<{
    table: ReturnType<typeof useDataTable<TRow>>['table'];
    /** The column's id, as declared in PHP: an option or boolean column. */
    column: string;
    title?: string;
}>();

// Not getColumn(): it logs its own warning for an unknown id.
const target = computed(() =>
    props.table.getAllLeafColumns().find((item) => item.id === props.column),
);
const declared = computed(() => target.value?.columnDef.meta?.column);

const problem = computed(() => {
    if (!target.value) {
        return 'is not a column of this table';
    }

    if (
        declared.value?.type !== 'option' &&
        declared.value?.type !== 'boolean'
    ) {
        return 'is not an option or boolean column';
    }

    return target.value.getCanFilter()
        ? null
        : 'is not filterable (->filterable() in PHP)';
});

if (problem.value) {
    warnDataTable(
        `DataTableFacetedFilter: "${props.column}" ${problem.value}, so it renders nothing.`,
    );
}

const label = computed(
    () => props.title ?? declared.value?.label ?? props.column,
);
const filter = computed(
    () => target.value?.getFilterValue() as DataTableFilterState | undefined,
);
const choices = computed(() =>
    declared.value
        ? facetChoices(
              declared.value,
              props.table.options.meta?.server?.value.facets[props.column],
              filter.value,
          )
        : [],
);
const checked = computed(() =>
    declared.value ? selectedChoices(declared.value, filter.value) : [],
);
const checkedLabels = computed(() =>
    choices.value
        .filter((choice) => checked.value.includes(choice.key))
        .map((choice) => choice.label),
);

function toggle(key: string) {
    if (!declared.value) {
        return;
    }

    const next = checked.value.includes(key)
        ? checked.value.filter((item) => item !== key)
        : [...checked.value, key];

    target.value?.setFilterValue(filterFromChoices(declared.value, next));
}

function clear() {
    target.value?.setFilterValue(undefined);
}
</script>

<template>
    <Popover v-if="!problem">
        <PopoverTrigger as-child>
            <Button
                data-slot="data-table-faceted-filter"
                variant="outline"
                size="sm"
                class="h-8 border-dashed font-normal"
            >
                <span
                    v-if="checked.length > 0"
                    role="button"
                    tabindex="0"
                    :aria-label="`Clear ${label} filter`"
                    class="rounded-sm opacity-70 transition-opacity hover:opacity-100 focus-visible:ring-1 focus-visible:ring-ring focus-visible:outline-none"
                    @click.stop="clear"
                    @keydown.enter.stop.prevent="clear"
                >
                    <CircleX />
                </span>
                <CirclePlus v-else />
                {{ label }}
                <template v-if="checked.length > 0">
                    <Separator
                        orientation="vertical"
                        class="mx-0.5 data-[orientation=vertical]:h-4"
                    />
                    <Badge
                        variant="secondary"
                        class="rounded-sm px-1 font-normal lg:hidden"
                    >
                        {{ checked.length }}
                    </Badge>
                    <div class="hidden items-center gap-1 lg:flex">
                        <Badge
                            v-if="checked.length > 2"
                            variant="secondary"
                            class="rounded-sm px-1 font-normal"
                        >
                            {{ checked.length }} selected
                        </Badge>
                        <template v-else>
                            <Badge
                                v-for="checkedLabel in checkedLabels"
                                :key="checkedLabel"
                                variant="secondary"
                                class="rounded-sm px-1 font-normal"
                            >
                                {{ checkedLabel }}
                            </Badge>
                        </template>
                    </div>
                </template>
            </Button>
        </PopoverTrigger>
        <PopoverContent align="start" class="w-50 p-0">
            <Command>
                <CommandInput :placeholder="label" />
                <CommandList class="max-h-full">
                    <CommandEmpty>No results found.</CommandEmpty>
                    <CommandGroup
                        class="max-h-75 scroll-py-1 overflow-x-hidden overflow-y-auto"
                    >
                        <CommandItem
                            v-for="choice in choices"
                            :key="choice.key"
                            :value="choice.label"
                            @select="toggle(choice.key)"
                        >
                            <div
                                data-slot="data-table-facet-check"
                                :data-checked="checked.includes(choice.key)"
                                :class="[
                                    'flex size-4 items-center justify-center rounded-[4px] border border-primary',
                                    checked.includes(choice.key)
                                        ? 'bg-primary text-primary-foreground'
                                        : 'opacity-50 [&_svg]:invisible',
                                ]"
                            >
                                <Check class="size-3.5 text-current" />
                            </div>
                            <span
                                data-slot="data-table-facet-label"
                                class="truncate"
                            >
                                {{ choice.label }}
                            </span>
                            <span
                                v-if="choice.count !== undefined"
                                data-slot="data-table-facet-count"
                                class="ms-auto font-mono text-xs"
                            >
                                {{ choice.count }}
                            </span>
                        </CommandItem>
                    </CommandGroup>
                    <template v-if="checked.length > 0">
                        <CommandSeparator />
                        <CommandGroup>
                            <CommandItem
                                value="Clear filters"
                                class="justify-center text-center"
                                @select="clear"
                            >
                                Clear filters
                            </CommandItem>
                        </CommandGroup>
                    </template>
                </CommandList>
            </Command>
        </PopoverContent>
    </Popover>
</template>
