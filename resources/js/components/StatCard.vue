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
    blue: { chip: 'from-blue-500 to-indigo-600', glow: 'bg-blue-500/15', dot: 'text-blue-400', line: 'from-blue-500', shadow: 'shadow-blue-500/40' },
    green: { chip: 'from-emerald-500 to-teal-600', glow: 'bg-emerald-500/15', dot: 'text-emerald-400', line: 'from-emerald-500', shadow: 'shadow-emerald-500/40' },
    orange: { chip: 'from-orange-400 to-orange-600', glow: 'bg-orange-500/15', dot: 'text-orange-400', line: 'from-orange-500', shadow: 'shadow-orange-500/40' },
    red: { chip: 'from-rose-500 to-red-600', glow: 'bg-rose-500/15', dot: 'text-rose-400', line: 'from-rose-500', shadow: 'shadow-rose-500/40' },
    violet: { chip: 'from-violet-500 to-purple-600', glow: 'bg-violet-500/15', dot: 'text-violet-400', line: 'from-violet-500', shadow: 'shadow-violet-500/40' },
    teal: { chip: 'from-cyan-500 to-sky-600', glow: 'bg-cyan-500/15', dot: 'text-cyan-400', line: 'from-cyan-500', shadow: 'shadow-cyan-500/40' },
};
const t = computed(() => tones[props.alert ? 'red' : props.tone]);
</script>

<template>
    <Card class="group relative overflow-hidden p-5 transition-all duration-300 hover:-translate-y-0.5 hover:shadow-lg">
        <div class="pointer-events-none absolute -top-10 -right-10 size-32 rounded-full blur-2xl transition-opacity group-hover:opacity-100" :class="[t.glow, 'opacity-70']" />
        <div class="pointer-events-none absolute inset-x-0 top-0 h-px bg-gradient-to-r from-transparent via-cyan-400/70 to-transparent opacity-0 transition-opacity group-hover:opacity-100" />
        <div class="relative flex items-start justify-between gap-3">
            <div class="min-w-0">
                <p class="tech-label flex items-center gap-1.5 text-muted-foreground">
                    <span class="pulse-dot" :class="t.dot" />{{ label }}
                </p>
                <p class="tabular font-display mt-2.5 text-[1.5rem] leading-none font-semibold tracking-tight whitespace-nowrap" :class="alert ? 'text-destructive' : ''">{{ value }}</p>
                <slot>
                    <p v-if="hint" class="tabular mt-1.5 font-mono text-[11px] text-muted-foreground">{{ hint }}</p>
                </slot>
            </div>
            <div v-if="icon" class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br text-white shadow-lg ring-1 ring-white/25" :class="[t.chip, t.shadow]">
                <component :is="icon" class="size-5" />
            </div>
        </div>
        <!-- barra de señal inferior -->
        <div class="absolute inset-x-5 bottom-0 h-[2px] origin-left rounded-full bg-gradient-to-r to-transparent" :class="t.line" style="animation: grow-x 0.9s 0.3s cubic-bezier(0.2, 0.7, 0.2, 1) both" />
    </Card>
</template>
