<script setup lang="ts">
import { Card, CardContent } from '@/components/ui/card';

defineProps<{ label: string; value: string | number; hint?: string; alert?: boolean }>();
</script>

<template>
    <Card>
        <CardContent class="pt-6">
            <p class="text-sm text-muted-foreground">{{ label }}</p>
            <p class="tabular text-2xl font-semibold" :class="alert ? 'text-destructive' : ''">{{ value }}</p>
            <p v-if="hint" class="tabular text-xs text-muted-foreground">{{ hint }}</p>
        </CardContent>
    </Card>
</template>
