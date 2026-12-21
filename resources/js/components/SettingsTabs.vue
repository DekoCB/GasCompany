<script setup lang="ts">
import { cn } from '@/lib/utils';
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

// Navegación entre las pantallas de Configuración (empresa y parámetros).
const tabs = [
    { title: 'Empresa', route: 'company.edit' },
    { title: 'Parámetros', route: 'parameters.edit' },
];

const page = usePage();
const current = computed(() => page.url.split('?')[0]);
</script>

<template>
    <nav class="flex gap-1 border-b" aria-label="Configuración">
        <Link
            v-for="tab in tabs"
            :key="tab.route"
            :href="route(tab.route)"
            :class="
                cn(
                    '-mb-px border-b-2 px-4 py-2 text-sm font-medium transition-colors',
                    current === route(tab.route, {}, false)
                        ? 'border-primary text-foreground'
                        : 'border-transparent text-muted-foreground hover:text-foreground',
                )
            "
        >
            {{ tab.title }}
        </Link>
    </nav>
</template>
