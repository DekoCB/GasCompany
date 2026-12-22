<script setup lang="ts">
import { formatMoney } from '@/lib/format';
import { computed } from 'vue';

const props = withDefaults(defineProps<{ items: { label: string; value: number }[]; money?: boolean }>(), { money: true });
const max = computed(() => Math.max(1, ...props.items.map((i) => i.value)));
</script>

<template>
    <p v-if="items.length === 0" class="py-6 text-center text-sm text-muted-foreground">Sin datos en este período.</p>
    <ul v-else class="space-y-3">
        <li v-for="item in items" :key="item.label">
            <div class="mb-1 flex justify-between gap-3 text-sm">
                <span class="truncate">{{ item.label }}</span>
                <span class="tabular shrink-0 font-medium">{{ money ? formatMoney(item.value) : item.value }}</span>
            </div>
            <div class="h-2.5 overflow-hidden rounded-full bg-muted">
                <div class="h-full rounded-full bg-gradient-to-r from-primary to-sky-400" :style="{ width: `${Math.max(1, (item.value / max) * 100)}%` }" />
            </div>
        </li>
    </ul>
</template>
