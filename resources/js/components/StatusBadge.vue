<script setup lang="ts">
import { Badge } from '@/components/ui/badge';

defineProps<{ active: boolean }>();
</script>

<template>
    <Badge :variant="active ? 'success' : 'secondary'">{{ active ? 'Activo' : 'Inactivo' }}</Badge>
</template>
