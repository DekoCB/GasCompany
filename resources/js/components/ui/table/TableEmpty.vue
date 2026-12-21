<script setup lang="ts">
import { Inbox } from 'lucide-vue-next';
import TableCell from './TableCell.vue';
import TableRow from './TableRow.vue';

withDefaults(defineProps<{ colspan: number; title?: string; description?: string }>(), {
    title: 'Sin resultados',
    description: 'No hay registros que coincidan con los filtros.',
});
</script>

<template>
    <TableRow class="hover:bg-transparent">
        <TableCell :colspan="colspan" class="py-14">
            <div class="flex flex-col items-center gap-2 text-center">
                <Inbox class="size-8 text-muted-foreground/60" />
                <p class="text-sm font-medium">{{ title }}</p>
                <p class="text-sm text-muted-foreground">{{ description }}</p>
                <slot />
            </div>
        </TableCell>
    </TableRow>
</template>
