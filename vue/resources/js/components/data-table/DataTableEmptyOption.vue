<script setup lang="ts">
import { Checkbox } from '@/components/ui/checkbox';

defineProps<{
    /** Whether the filter keeps the rows without a value. */
    checked: boolean;
    /** The rows without a value, from the column's facet. */
    count?: number;
}>();

const emit = defineEmits<{ toggle: [checked: boolean] }>();
</script>

<template>
    <label
        data-slot="data-table-empty-filter"
        class="flex cursor-pointer items-center gap-2 text-sm"
    >
        <Checkbox
            :model-value="checked"
            @update:model-value="emit('toggle', $event === true)"
        />
        No value
        <span
            v-if="count !== undefined"
            data-slot="data-table-empty-count"
            class="ms-auto font-mono text-xs"
        >
            {{ count }}
        </span>
    </label>
</template>
