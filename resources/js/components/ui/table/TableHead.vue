<script setup lang="ts">
import { cn } from '@/lib/utils';
import type { HTMLAttributes } from 'vue';

const props = defineProps<{ class?: HTMLAttributes['class'] }>();
</script>

<template>
    <th :class="cn('h-11 px-4 text-left align-middle text-xs font-semibold tracking-wide text-muted-foreground uppercase', props.class)">
        <slot />
    </th>
</template>
