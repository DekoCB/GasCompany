<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

defineProps<{ current: 'stock' | 'kardex' | 'warehouses' }>();

const tabs = [
    { key: 'stock', label: 'Existencias', href: () => route('inventory.stock') },
    { key: 'kardex', label: 'Kardex', href: () => route('inventory.kardex') },
    { key: 'warehouses', label: 'Almacenes', href: () => route('warehouses.index') },
] as const;
</script>

<template>
    <nav class="flex gap-1 overflow-x-auto border-b" aria-label="Secciones de inventario">
        <Link
            v-for="tab in tabs"
            :key="tab.key"
            :href="tab.href()"
            class="-mb-px border-b-2 px-4 py-2 text-sm font-medium whitespace-nowrap transition-colors"
            :class="current === tab.key ? 'border-primary text-foreground' : 'border-transparent text-muted-foreground hover:text-foreground'"
            :aria-current="current === tab.key ? 'page' : undefined"
        >
            {{ tab.label }}
        </Link>
    </nav>
</template>
