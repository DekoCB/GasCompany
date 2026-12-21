<script setup lang="ts">
import { TableHead } from '@/components/ui/table';
import type { SortDirection } from '@/types';
import { ArrowDown, ArrowUp, ArrowUpDown } from 'lucide-vue-next';

defineProps<{
    column: string;
    sort: string;
    direction: SortDirection;
}>();
defineEmits<{ (e: 'sort', column: string): void }>();
</script>

<template>
    <TableHead :aria-sort="sort === column ? (direction === 'asc' ? 'ascending' : 'descending') : 'none'">
        <button type="button" class="inline-flex items-center gap-1 uppercase hover:text-foreground" @click="$emit('sort', column)">
            <slot />
            <ArrowUp v-if="sort === column && direction === 'asc'" class="size-3.5" />
            <ArrowDown v-else-if="sort === column" class="size-3.5" />
            <ArrowUpDown v-else class="size-3.5 opacity-40" />
        </button>
    </TableHead>
</template>
