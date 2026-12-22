<script setup lang="ts">
import { cn } from '@/lib/utils';
import type { HTMLAttributes } from 'vue';

const props = defineProps<{
    class?: HTMLAttributes['class'];
}>();
</script>

<template>
    <div :class="cn('tech-card reveal rounded-2xl border border-border/70 bg-card/90 text-card-foreground shadow-[0_1px_2px_rgba(16,24,40,0.04),0_12px_32px_-20px_rgba(16,24,40,0.28)] backdrop-blur-sm dark:shadow-[0_1px_2px_rgba(0,0,0,0.4),0_16px_36px_-22px_rgba(0,0,0,0.8)]', props.class)">
        <slot />
    </div>
</template>
