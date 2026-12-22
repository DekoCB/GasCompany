<script setup lang="ts">
import { cn } from '@/lib/utils';
import type { HTMLAttributes } from 'vue';

const props = defineProps<{ class?: HTMLAttributes['class'] }>();
</script>

<template>
    <th :class="cn('h-11 px-4 text-left align-middle font-mono text-[10.5px] font-medium tracking-[0.14em] text-muted-foreground uppercase', props.class)">
        <slot />
    </th>
</template>
