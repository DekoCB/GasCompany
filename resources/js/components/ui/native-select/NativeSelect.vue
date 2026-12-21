<script setup lang="ts">
import { cn } from '@/lib/utils';
import { useVModel } from '@vueuse/core';
import { ChevronDown } from 'lucide-vue-next';
import type { HTMLAttributes } from 'vue';

/**
 * Select nativo con la apariencia de los demás campos. Se usa el elemento del
 * navegador a propósito: es accesible por defecto, funciona bien en móvil y no
 * agrega peso de JavaScript.
 */
// Los atributos (id, aria-label, required, disabled…) deben llegar al <select>, no al contenedor.
defineOptions({ inheritAttrs: false });

const props = defineProps<{
    modelValue?: string | number | null;
    class?: HTMLAttributes['class'];
}>();

const emits = defineEmits<{
    (e: 'update:modelValue', payload: string): void;
}>();

const modelValue = useVModel(props, 'modelValue', emits, { passive: true });
</script>

<template>
    <div class="relative">
        <select
            v-bind="$attrs"
            v-model="modelValue"
            :class="
                cn(
                    'flex h-10 w-full appearance-none rounded-md border border-input bg-background py-2 pr-9 pl-3 text-base ring-offset-background focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50 md:text-sm',
                    props.class,
                )
            "
        >
            <slot />
        </select>
        <ChevronDown class="pointer-events-none absolute top-1/2 right-3 size-4 -translate-y-1/2 text-muted-foreground" />
    </div>
</template>
