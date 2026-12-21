<script setup lang="ts">
import { Badge } from '@/components/ui/badge';
import { computed } from 'vue';

const props = defineProps<{ state: 'paid' | 'overdue' | 'pending'; annulled?: boolean }>();

const config = computed(() => {
    if (props.annulled) return { label: 'Anulada', variant: 'secondary' as const };
    switch (props.state) {
        case 'paid':
            return { label: 'Pagada', variant: 'success' as const };
        case 'overdue':
            return { label: 'Vencida', variant: 'destructive' as const };
        default:
            return { label: 'Pendiente', variant: 'warning' as const };
    }
});
</script>

<template>
    <Badge :variant="config.variant">{{ config.label }}</Badge>
</template>
