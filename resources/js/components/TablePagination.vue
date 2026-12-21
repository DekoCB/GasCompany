<script setup lang="ts">
import { Button } from '@/components/ui/button';
import type { Paginated } from '@/types';
import { ChevronLeft, ChevronRight } from 'lucide-vue-next';
import { computed } from 'vue';

const props = defineProps<{ meta: Omit<Paginated<unknown>, 'data'> }>();
const emit = defineEmits<{ (e: 'page', page: number): void }>();

/** Ventana de páginas alrededor de la actual (máx. 5), sin depender de textos del paginador. */
const pages = computed(() => {
    const { current_page: current, last_page: last } = props.meta;
    const start = Math.max(1, Math.min(current - 2, last - 4));
    const end = Math.min(last, start + 4);
    return Array.from({ length: end - start + 1 }, (_, i) => start + i);
});
</script>

<template>
    <div class="flex flex-col items-center justify-between gap-3 border-t px-4 py-3 sm:flex-row">
        <p class="text-sm text-muted-foreground tabular">
            <template v-if="meta.total > 0">Mostrando {{ meta.from }}–{{ meta.to }} de {{ meta.total }}</template>
            <template v-else>Sin registros</template>
        </p>

        <nav v-if="meta.last_page > 1" class="flex items-center gap-1" aria-label="Paginación">
            <Button
                variant="outline"
                size="icon"
                class="size-8"
                :disabled="meta.current_page <= 1"
                aria-label="Página anterior"
                @click="emit('page', meta.current_page - 1)"
            >
                <ChevronLeft />
            </Button>
            <Button
                v-for="page in pages"
                :key="page"
                :variant="page === meta.current_page ? 'default' : 'outline'"
                size="sm"
                class="min-w-8 tabular"
                :aria-current="page === meta.current_page ? 'page' : undefined"
                @click="emit('page', page)"
            >
                {{ page }}
            </Button>
            <Button
                variant="outline"
                size="icon"
                class="size-8"
                :disabled="meta.current_page >= meta.last_page"
                aria-label="Página siguiente"
                @click="emit('page', meta.current_page + 1)"
            >
                <ChevronRight />
            </Button>
        </nav>
    </div>
</template>
