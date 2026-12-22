<script setup lang="ts" generic="TRow extends DataTableRow">
import { CirclePlus, CircleX } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { Separator } from '@/components/ui/separator';
import { Slider } from '@/components/ui/slider';
import DataTableEmptyOption from '@/components/data-table/DataTableEmptyOption.vue';
import type { useDataTable } from '@/composables/useDataTable';
import {
    emptyCount,
    rangeFromInputs,
    rangeLabel,
    warnDataTable,
    withEmptyRows,
    withNoValue,
} from '@/lib/data-table';
import { defaultLocale } from '@/lib/data-table-format';
import type {
    DataTableFilterState,
    DataTableRange,
    DataTableRow,
} from '@/types/data-table';

const props = defineProps<{
    table: ReturnType<typeof useDataTable<TRow>>['table'];
    /** The column's id, as declared in PHP: a number column. */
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

    if (declared.value?.type !== 'number') {
        return 'is not a number column';
    }

    return target.value.getCanFilter()
        ? null
        : 'is not filterable (->filterable() in PHP)';
});

if (problem.value) {
    warnDataTable(
        `DataTableRangeFilter: "${props.column}" ${problem.value}, so it renders nothing.`,
    );
}

const label = computed(
    () => props.title ?? declared.value?.label ?? props.column,
);
const filter = computed(
    () => target.value?.getFilterValue() as DataTableFilterState | undefined,
);

// "No value" shows when the facet counts rows without one, or while it is on.
const emptyRows = computed(() =>
    emptyCount(props.table.options.meta?.server?.value.facets[props.column]),
);
const offersEmpty = computed(
    () => (emptyRows.value ?? 0) > 0 || filter.value?.empty === true,
);

function toggleEmpty(on: boolean) {
    target.value?.setFilterValue(withEmptyRows(filter.value, on));
}
const range = computed(() =>
    Array.isArray(filter.value?.value)
        ? (filter.value.value as DataTableRange<number>)
        : null,
);

// The facet's bounds, when the column is faceted: the inputs' hints and the slider's ends.
const bounds = computed(() => {
    const facet = props.table.options.meta?.server?.value.facets[props.column];

    return facet &&
        !Array.isArray(facet) &&
        typeof facet.min === 'number' &&
        typeof facet.max === 'number'
        ? { min: facet.min, max: facet.max }
        : null;
});
const step = computed(() =>
    bounds.value &&
    Number.isInteger(bounds.value.min) &&
    Number.isInteger(bounds.value.max)
        ? 1
        : 0.01,
);

// What the inputs hold, as typed: "1." stays "1." while it reads as 1. A number input's
// v-model gives numbers once they parse.
const min = ref<string | number>('');
const max = ref<string | number>('');
const typed = () => rangeFromInputs(String(min.value), String(max.value));

watch(
    range,
    (value) => {
        if (JSON.stringify(typed()) === JSON.stringify(value)) {
            return;
        }

        min.value = value?.[0] === null || !value ? '' : String(value[0]);
        max.value = value?.[1] === null || !value ? '' : String(value[1]);
    },
    { immediate: true },
);

const slider = computed(() => {
    const ends = bounds.value;
    const value = typed();

    return ends ? [value?.[0] ?? ends.min, value?.[1] ?? ends.max] : [];
});

function write() {
    const value = typed();
    const empty = filter.value?.empty;

    target.value?.setFilterValue(
        value === null && empty === undefined
            ? undefined
            : { value, ...(empty === undefined ? {} : { empty }) },
    );
}

function slide(values: number[] | undefined) {
    min.value = values?.[0] === undefined ? '' : String(values[0]);
    max.value = values?.[1] === undefined ? '' : String(values[1]);
}

function clear() {
    min.value = '';
    max.value = '';
    target.value?.setFilterValue(undefined);
}
</script>

<template>
    <Popover v-if="!problem">
        <PopoverTrigger as-child>
            <Button
                data-slot="data-table-range-filter"
                variant="outline"
                size="sm"
                class="h-8 border-dashed font-normal"
            >
                <span
                    v-if="filter"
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
                <template v-if="range || filter?.empty === true">
                    <Separator
                        orientation="vertical"
                        class="mx-0.5 data-[orientation=vertical]:h-4"
                    />
                    <span>{{
                        withNoValue(
                            range ? rangeLabel(range, defaultLocale()) : '',
                            filter?.empty,
                        )
                    }}</span>
                </template>
            </Button>
        </PopoverTrigger>
        <PopoverContent align="start" class="flex w-auto flex-col gap-4 p-4">
            <p class="leading-none font-medium">{{ label }}</p>
            <div class="flex items-center gap-4">
                <Input
                    v-model="min"
                    type="number"
                    inputmode="decimal"
                    aria-label="Min"
                    :placeholder="bounds ? String(bounds.min) : ''"
                    :step="step"
                    class="h-8 w-24"
                    @update:model-value="write"
                />
                <Input
                    v-model="max"
                    type="number"
                    inputmode="decimal"
                    aria-label="Max"
                    :placeholder="bounds ? String(bounds.max) : ''"
                    :step="step"
                    class="h-8 w-24"
                    @update:model-value="write"
                />
            </div>
            <Slider
                v-if="bounds"
                :model-value="slider"
                :min="bounds.min"
                :max="bounds.max"
                :step="step"
                :aria-label="`${label} range`"
                @update:model-value="slide"
                @value-commit="write"
            />
            <DataTableEmptyOption
                v-if="offersEmpty"
                :checked="filter?.empty === true"
                :count="emptyRows"
                @toggle="toggleEmpty"
            />
            <Button
                variant="outline"
                size="sm"
                class="h-8"
                :disabled="!filter"
                @click="clear"
            >
                Clear filter
            </Button>
        </PopoverContent>
    </Popover>
</template>
