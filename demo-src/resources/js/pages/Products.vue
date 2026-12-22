<script setup lang="ts">
import { Head } from '@inertiajs/vue3';

defineProps<{
    products: unknown;
}>();
</script>

<template>
    <Head title="Products" />
    <main class="p-6">
        <pre class="text-xs">{{ JSON.stringify(products, null, 2) }}</pre>
    </main>
</template>
