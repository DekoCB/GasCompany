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
                <span class="tabular shrink-0 font-mono text-[13px] font-medium">{{ money ? formatMoney(item.value) : item.value }}</span>
            </div>
            <div class="h-2 overflow-hidden rounded-sm bg-muted [background-image:repeating-linear-gradient(90deg,transparent_0,transparent_9px,hsl(var(--background)/0.7)_9px,hsl(var(--background)/0.7)_10px)]">
                <div class="h-full origin-left rounded-sm bg-gradient-to-r from-primary to-cyan-300 shadow-[0_0_10px_hsl(190_95%_55%/0.5)]" :style="{ width: `${Math.max(1, (item.value / max) * 100)}%`, animation: 'grow-x 0.8s cubic-bezier(0.2,0.7,0.2,1) both' }" />
            </div>
        </li>
    </ul>
</template>
