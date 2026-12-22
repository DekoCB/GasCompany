<script setup lang="ts">
import { cn } from '@/lib/utils';
import type { HTMLAttributes } from 'vue';

const props = defineProps<{ class?: HTMLAttributes['class'] }>();
</script>

<template>
    <tr :class="cn('border-b transition-all hover:bg-primary/[0.05] hover:shadow-[inset_2px_0_0_hsl(var(--primary))] dark:hover:bg-white/[0.035] data-[state=selected]:bg-muted', props.class)">
        <slot />
    </tr>
</template>
