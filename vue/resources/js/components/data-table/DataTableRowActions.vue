<script setup lang="ts">
import { Ellipsis } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';

defineProps<{
    /** The button's accessible name: it only shows an icon. */
    label: string;
}>();
</script>

<template>
    <DropdownMenu>
        <DropdownMenuTrigger as-child>
            <Button
                data-slot="data-table-row-actions"
                variant="ghost"
                size="icon"
                class="size-8 text-muted-foreground data-[state=open]:bg-accent"
                :aria-label="label"
            >
                <Ellipsis />
            </Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="end">
            <slot />
        </DropdownMenuContent>
    </DropdownMenu>
</template>
