<script setup lang="ts">
import { Check, Minus } from '@lucide/vue';
import { computed } from 'vue';
import { Badge } from '@/components/ui/badge';
import { formatCell } from '@/lib/data-table-format';
import type { DataTableColumn } from '@/types/data-table';

const props = defineProps<{
    column: DataTableColumn;
    value: unknown;
    /** The table's time zone, for datetimes. */
    timeZone?: string;
}>();

const display = computed(() =>
    formatCell(props.column, props.value, undefined, props.timeZone),
);
</script>

<template>
    <template v-if="typeof display === 'boolean'">
        <Check v-if="display" class="size-4" aria-hidden="true" />
        <Minus v-else class="size-4 text-muted-foreground" aria-hidden="true" />
        <span class="sr-only">{{ display ? 'Yes' : 'No' }}</span>
    </template>
    <div v-else-if="Array.isArray(display)" class="flex items-center gap-1">
        <Badge
            v-for="(item, index) in display"
            :key="index"
            variant="secondary"
        >
            {{ item }}
        </Badge>
    </div>
    <span
        v-else-if="display !== null"
        class="block truncate"
        :class="{ 'tabular-nums': column.type === 'number' }"
        :title="display"
    >
        {{ display }}
    </span>
</template>
