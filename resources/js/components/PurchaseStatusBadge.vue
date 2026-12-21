<script setup lang="ts">
import { Badge } from '@/components/ui/badge';
import { computed } from 'vue';

const props = defineProps<{ status: string }>();

const config = computed(() => {
    switch (props.status) {
        case 'received':
            return { label: 'Recibida', variant: 'success' as const };
        case 'annulled':
            return { label: 'Anulada', variant: 'destructive' as const };
        default:
            return { label: 'Borrador', variant: 'secondary' as const };
    }
});
</script>

<template>
    <Badge :variant="config.variant">{{ config.label }}</Badge>
</template>
