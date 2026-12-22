<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import ProductController from '@/actions/App/Http/Controllers/ProductController';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

defineProps<{
    product: {
        id: number;
        name: string;
        sku: string | null;
        price: string | null;
        stock: number;
    };
}>();
</script>

<template>
    <Head title="Edit product" />
    <Form
        v-bind="ProductController.update.form(product.id)"
        v-slot="{ errors, processing }"
        class="max-w-md space-y-6 p-4"
    >
        <h1 class="text-lg font-medium">Edit product</h1>
        <div class="grid gap-2">
            <Label for="name">Name</Label>
            <Input
                id="name"
                name="name"
                :default-value="product.name"
                required
            />
            <InputError :message="errors.name" />
        </div>
        <div class="grid gap-2">
            <Label for="sku">SKU</Label>
            <Input id="sku" name="sku" :default-value="product.sku ?? ''" />
            <InputError :message="errors.sku" />
        </div>
        <div class="grid gap-2">
            <Label for="price">Price</Label>
            <Input
                id="price"
                name="price"
                type="number"
                min="0"
                step="0.01"
                :default-value="product.price ?? ''"
            />
            <InputError :message="errors.price" />
        </div>
        <div class="grid gap-2">
            <Label for="stock">Stock</Label>
            <Input
                id="stock"
                name="stock"
                type="number"
                min="0"
                :default-value="product.stock"
                required
            />
            <InputError :message="errors.stock" />
        </div>
        <Button type="submit" :disabled="processing">Save</Button>
    </Form>
</template>
