<script setup lang="ts">
import { X } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { Separator } from '@/components/ui/separator';

defineProps<{ count: number }>();

const emit = defineEmits<{ clear: [] }>();
</script>

<template>
    <div
        data-slot="data-table-selection-bar"
        role="toolbar"
        aria-label="Selected rows"
        class="fixed bottom-4 left-1/2 z-50 flex max-w-[calc(100vw-2rem)] -translate-x-1/2 animate-in items-center gap-2 rounded-lg border bg-card px-2 py-1.5 text-card-foreground shadow-lg duration-200 fade-in-0 slide-in-from-bottom-4 motion-reduce:animate-none"
    >
        <div
            class="flex h-8 items-center gap-1 rounded-md border pr-1 pl-2.5 text-sm font-medium whitespace-nowrap tabular-nums"
        >
            {{ count }} selected
            <Button
                variant="ghost"
                size="icon"
                class="size-6"
                aria-label="Clear selection"
                @click="emit('clear')"
            >
                <X />
            </Button>
        </div>
        <Separator
            orientation="vertical"
            class="data-[orientation=vertical]:h-5"
        />
        <slot />
    </div>
</template>
