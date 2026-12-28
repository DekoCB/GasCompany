<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

defineProps<{ current: 'report' | 'receipts' | 'kardex' }>();

const tabs = [
    { key: 'report', label: 'Reporte diario', href: () => route('plant.report') },
    { key: 'receipts', label: 'Compras de GLP', href: () => route('plant.receipts') },
    { key: 'kardex', label: 'Kardex de cilindros', href: () => route('plant.kardex') },
] as const;
</script>

<template>
    <nav class="flex gap-1 overflow-x-auto border-b" aria-label="Secciones de planta">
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
