<script setup lang="ts" generic="TRow extends DataTableRow">
import { getLocalTimeZone, today } from '@internationalized/date';
import type { DateValue } from '@internationalized/date';
import { CalendarIcon, ChevronDown, CircleX } from '@lucide/vue';
import { RangeCalendarRoot } from 'reka-ui';
import { computed, shallowRef, watch } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import {
    RangeCalendarCell,
    RangeCalendarCellTrigger,
    RangeCalendarGrid,
    RangeCalendarGridBody,
    RangeCalendarGridHead,
    RangeCalendarGridRow,
    RangeCalendarHeadCell,
    RangeCalendarHeader,
    RangeCalendarNextButton,
    RangeCalendarPrevButton,
} from '@/components/ui/range-calendar';
import { Separator } from '@/components/ui/separator';
import DataTableEmptyOption from '@/components/data-table/DataTableEmptyOption.vue';
import type { useDataTable } from '@/composables/useDataTable';
import {
    calendarRange,
    dayRangeLabel,
    daysFromCalendar,
    emptyCount,
    warnDataTable,
    withEmptyRows,
    withNoValue,
} from '@/lib/data-table';
import type { DataTableCalendarRange } from '@/lib/data-table';
import { defaultLocale } from '@/lib/data-table-format';
import type {
    DataTableFilterState,
    DataTableRange,
    DataTableRow,
} from '@/types/data-table';

const props = defineProps<{
    table: ReturnType<typeof useDataTable<TRow>>['table'];
    /** The column's id, as declared in PHP: a date or datetime column. */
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
        declared.value?.type !== 'date' &&
        declared.value?.type !== 'datetime'
    ) {
        return 'is not a date or datetime column';
    }

    return target.value.getCanFilter()
        ? null
        : 'is not filterable (->filterable() in PHP)';
});

if (problem.value) {
    warnDataTable(
        `DataTableDateFilter: "${props.column}" ${problem.value}, so it renders nothing.`,
    );
}

const locale = defaultLocale();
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
const days = computed(() =>
    Array.isArray(filter.value?.value)
        ? (filter.value.value as DataTableRange<string>)
        : null,
);

// The calendar's own range: its start alone while the end is being chosen. Shallow: a deep ref
// would unwrap the date classes into plain objects.
const selected = shallowRef<DataTableCalendarRange>(calendarRange(days.value));

// The month the calendar opens on: the filter's start, else the latest day with rows, else today.
const month = shallowRef<DateValue>(opening());

function opening(): DateValue {
    const facet = props.table.options.meta?.server?.value.facets[props.column];
    const latest =
        facet && !Array.isArray(facet)
            ? calendarRange([facet.max, null]).start
            : undefined;

    return selected.value.start ?? latest ?? today(getLocalTimeZone());
}

watch(days, (value) => {
    selected.value = calendarRange(value);
    month.value = opening();
});

// The month and year pickers, as tablecn's calendar has them.
const months = Array.from({ length: 12 }, (_, index) => ({
    value: index + 1,
    label: new Intl.DateTimeFormat(locale, {
        month: 'short',
        timeZone: 'UTC',
    }).format(new Date(Date.UTC(2000, index, 1))),
}));

// The years with rows when the column is faceted, else a century back and ten years ahead.
const years = computed(() => {
    const facet = props.table.options.meta?.server?.value.facets[props.column];
    const bounds =
        facet && !Array.isArray(facet)
            ? calendarRange([facet.min, facet.max])
            : calendarRange(null);
    const now = today(getLocalTimeZone()).year;
    const first = Math.min(bounds.start?.year ?? now - 100, month.value.year);
    const last = Math.max(bounds.end?.year ?? now + 10, month.value.year);

    return Array.from(
        { length: last - first + 1 },
        (_, index) => first + index,
    );
});

function showMonth(event: Event) {
    month.value = month.value.set({
        month: Number((event.target as HTMLSelectElement).value),
    });
}

function showYear(event: Event) {
    month.value = month.value.set({
        year: Number((event.target as HTMLSelectElement).value),
    });
}

function choose(range: DataTableCalendarRange) {
    selected.value = range;

    const value = daysFromCalendar(range);

    // The calendar also echoes a range set from here (a clear, the server's), already applied.
    if (
        value === 'incomplete' ||
        JSON.stringify(value) === JSON.stringify(days.value)
    ) {
        return;
    }

    const empty = filter.value?.empty;

    target.value?.setFilterValue(
        value === null && empty === undefined
            ? undefined
            : { value, ...(empty === undefined ? {} : { empty }) },
    );
}

function clear() {
    selected.value = calendarRange(null);
    target.value?.setFilterValue(undefined);
}
</script>

<template>
    <Popover v-if="!problem">
        <PopoverTrigger as-child>
            <Button
                data-slot="data-table-date-filter"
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
                <CalendarIcon v-else />
                {{ label }}
                <template v-if="days || filter?.empty === true">
                    <Separator
                        orientation="vertical"
                        class="mx-0.5 data-[orientation=vertical]:h-4"
                    />
                    <span>{{
                        withNoValue(
                            days ? dayRangeLabel(days, locale) : '',
                            filter?.empty,
                        )
                    }}</span>
                </template>
            </Button>
        </PopoverTrigger>
        <PopoverContent align="start" class="w-auto p-2">
            <RangeCalendarRoot
                v-slot="{ grid, weekDays }"
                v-model:placeholder="month"
                data-slot="range-calendar"
                :model-value="selected"
                :locale="locale"
                weekday-format="short"
                @update:model-value="choose"
            >
                <RangeCalendarHeader class="h-7 pt-0">
                    <RangeCalendarPrevButton
                        class="left-0 border-transparent opacity-100 shadow-none hover:bg-accent"
                    />
                    <div class="flex items-center gap-1.5 text-sm font-medium">
                        <label
                            class="relative inline-flex h-7 items-center gap-1 rounded-md px-1.5 focus-within:ring-2 focus-within:ring-ring/50 hover:bg-accent"
                        >
                            {{ months[month.month - 1].label }}
                            <ChevronDown
                                class="size-3.5 text-muted-foreground"
                            />
                            <select
                                aria-label="Choose the month"
                                class="absolute inset-0 cursor-pointer bg-popover opacity-0"
                                :value="month.month"
                                @change="showMonth"
                            >
                                <option
                                    v-for="item in months"
                                    :key="item.value"
                                    :value="item.value"
                                >
                                    {{ item.label }}
                                </option>
                            </select>
                        </label>
                        <label
                            class="relative inline-flex h-7 items-center gap-1 rounded-md px-1.5 focus-within:ring-2 focus-within:ring-ring/50 hover:bg-accent"
                        >
                            {{ month.year }}
                            <ChevronDown
                                class="size-3.5 text-muted-foreground"
                            />
                            <select
                                aria-label="Choose the year"
                                class="absolute inset-0 cursor-pointer bg-popover opacity-0"
                                :value="month.year"
                                @change="showYear"
                            >
                                <option
                                    v-for="year in years"
                                    :key="year"
                                    :value="year"
                                >
                                    {{ year }}
                                </option>
                            </select>
                        </label>
                    </div>
                    <RangeCalendarNextButton
                        class="right-0 border-transparent opacity-100 shadow-none hover:bg-accent"
                    />
                </RangeCalendarHeader>
                <RangeCalendarGrid
                    v-for="shown in grid"
                    :key="shown.value.toString()"
                    class="mt-2"
                >
                    <RangeCalendarGridHead>
                        <RangeCalendarGridRow>
                            <RangeCalendarHeadCell
                                v-for="day in weekDays"
                                :key="day"
                                class="w-7"
                            >
                                {{ day.slice(0, 2) }}
                            </RangeCalendarHeadCell>
                        </RangeCalendarGridRow>
                    </RangeCalendarGridHead>
                    <RangeCalendarGridBody>
                        <RangeCalendarGridRow
                            v-for="(week, index) in shown.rows"
                            :key="index"
                            class="mt-1 w-full"
                        >
                            <RangeCalendarCell
                                v-for="day in week"
                                :key="day.toString()"
                                :date="day"
                            >
                                <RangeCalendarCellTrigger
                                    :day="day"
                                    :month="shown.value"
                                    class="size-7"
                                />
                            </RangeCalendarCell>
                        </RangeCalendarGridRow>
                    </RangeCalendarGridBody>
                </RangeCalendarGrid>
            </RangeCalendarRoot>
            <template v-if="offersEmpty">
                <Separator class="my-2" />
                <DataTableEmptyOption
                    class="px-1 pb-1"
                    :checked="filter?.empty === true"
                    :count="emptyRows"
                    @toggle="toggleEmpty"
                />
            </template>
        </PopoverContent>
    </Popover>
</template>
