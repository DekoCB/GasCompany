<script setup lang="ts">
import { Card } from '@/components/ui/card';
import type { Component } from 'vue';
import { computed } from 'vue';

const props = withDefaults(
    defineProps<{
        label: string;
        value: string | number;
        hint?: string;
        alert?: boolean;
        icon?: Component;
        tone?: 'blue' | 'green' | 'orange' | 'red' | 'violet' | 'teal';
    }>(),
    { tone: 'blue' },
);

const tones = {
    blue: { chip: 'from-blue-500 to-indigo-600', glow: 'bg-blue-500/15' },
    green: { chip: 'from-emerald-500 to-teal-600', glow: 'bg-emerald-500/15' },
    orange: { chip: 'from-orange-400 to-orange-600', glow: 'bg-orange-500/15' },
    red: { chip: 'from-rose-500 to-red-600', glow: 'bg-rose-500/15' },
    violet: { chip: 'from-violet-500 to-purple-600', glow: 'bg-violet-500/15' },
    teal: { chip: 'from-cyan-500 to-sky-600', glow: 'bg-cyan-500/15' },
};
const t = computed(() => tones[props.alert ? 'red' : props.tone]);
</script>

<template>
    <Card class="group relative overflow-hidden p-5 transition-all duration-300 hover:-translate-y-0.5 hover:shadow-lg">
        <div class="pointer-events-none absolute -top-10 -right-10 size-32 rounded-full blur-2xl transition-opacity group-hover:opacity-100" :class="[t.glow, 'opacity-70']" />
        <div class="relative flex items-start justify-between gap-3">
            <div class="min-w-0">
                <p class="text-sm font-medium text-muted-foreground">{{ label }}</p>
                <p class="tabular mt-1.5 text-2xl font-semibold tracking-tight" :class="alert ? 'text-destructive' : ''">{{ value }}</p>
                <slot>
                    <p v-if="hint" class="tabular mt-1 text-xs text-muted-foreground">{{ hint }}</p>
                </slot>
            </div>
            <div v-if="icon" class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br text-white shadow-lg ring-1 ring-white/20" :class="t.chip">
                <component :is="icon" class="size-5" />
            </div>
        </div>
    </Card>
</template>
