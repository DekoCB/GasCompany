<script setup lang="ts">
import { cn } from '@/lib/utils';
import { Check } from 'lucide-vue-next';
import type { CheckboxRootProps } from 'radix-vue';
import { CheckboxIndicator, CheckboxRoot } from 'radix-vue';
import { computed, type HTMLAttributes } from 'vue';

/**
 * Casilla de verificación. radix-vue 1.x controla el estado con `checked` /
 * `update:checked`; aquí se acepta también `modelValue` / `update:modelValue`
 * (v-model estándar de Vue) y se mantienen ambos eventos.
 */
const props = defineProps<
    Omit<CheckboxRootProps, 'checked'> & { modelValue?: boolean | 'indeterminate'; checked?: boolean | 'indeterminate'; class?: HTMLAttributes['class'] }
>();
const emits = defineEmits<{
    (e: 'update:modelValue', value: boolean): void;
    (e: 'update:checked', value: boolean): void;
}>();

const delegatedProps = computed(() => {
    // eslint-disable-next-line @typescript-eslint/no-unused-vars
    const { class: _class, modelValue, checked, ...rest } = props;

    return { ...rest, checked: modelValue ?? checked };
});

const onUpdate = (value: boolean) => {
    emits('update:modelValue', value);
    emits('update:checked', value);
};
</script>

<template>
    <CheckboxRoot
        v-bind="delegatedProps"
        :class="
            cn(
                'peer size-5 shrink-0 rounded-sm border border-input ring-offset-background focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50 data-[state=checked]:border-accent-foreground data-[state=checked]:bg-primary data-[state=checked]:text-primary-foreground',
                props.class,
            )
        "
        @update:checked="onUpdate"
    >
        <CheckboxIndicator class="flex h-full w-full items-center justify-center text-current">
            <slot>
                <Check class="size-3.5 stroke-3" />
            </slot>
        </CheckboxIndicator>
    </CheckboxRoot>
</template>
