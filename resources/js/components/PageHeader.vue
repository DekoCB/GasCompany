<script setup lang="ts">
import { resolveIcon } from '@/lib/icons';
import type { SharedData } from '@/types';
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = withDefaults(
    defineProps<{
        title: string;
        description?: string;
        /** "welcome" es la versión grande del inicio, con ilustración. */
        variant?: 'page' | 'welcome';
    }>(),
    { variant: 'page' },
);

// El ícono y la sección salen del módulo de navegación al que pertenece la página actual.
const page = usePage<SharedData>();
const current = computed(() => {
    const path = page.url.split('?')[0];
    let best: { icon: string; group: string; len: number } | null = null;
    for (const group of page.props.navigation ?? []) {
        for (const item of group.items) {
            if ((path === item.href || path.startsWith(item.href + '/')) && (!best || item.href.length > best.len)) {
                best = { icon: item.icon, group: group.label, len: item.href.length };
            }
        }
    }
    return best;
});
const Icon = computed(() => (current.value ? resolveIcon(current.value.icon) : null));
</script>

<template>
    <header class="hero reveal relative isolate overflow-hidden rounded-2xl text-white shadow-[0_18px_40px_-22px_rgba(16,40,110,0.75)] ring-1 ring-white/10" :class="props.variant === 'welcome' ? 'px-6 py-8 md:px-9 md:py-10' : 'px-5 py-5 md:px-7 md:py-6'">
        <!-- fondo: degradado de marca, brillos y trama -->
        <div class="pointer-events-none absolute inset-0 -z-10 bg-[linear-gradient(120deg,#0c1b40_0%,#14337c_52%,#1c5fd6_100%)] dark:bg-[linear-gradient(120deg,#070d1f_0%,#0e1d46_52%,#16358a_100%)]" />
        <div class="pointer-events-none absolute -top-24 -right-16 -z-10 size-72 rounded-full bg-orange-500/30 blur-3xl" />
        <div class="pointer-events-none absolute -bottom-28 left-1/3 -z-10 size-72 rounded-full bg-sky-400/20 blur-3xl" />
        <div class="pointer-events-none absolute inset-0 -z-10 opacity-[0.07] [background-image:linear-gradient(#fff_1px,transparent_1px),linear-gradient(90deg,#fff_1px,transparent_1px)] [background-size:34px_34px] [mask-image:linear-gradient(90deg,transparent,#000_70%)]" />

        <!-- haz de escaneo y marcas de esquina -->
        <div class="pointer-events-none absolute inset-x-0 bottom-0 -z-10 h-px overflow-hidden">
            <div class="h-px w-1/4 bg-gradient-to-r from-transparent via-cyan-300 to-transparent" style="animation: scan 5s linear infinite" />
        </div>
        <div class="pointer-events-none absolute top-3 left-3 size-3 border-t border-l border-cyan-300/60" />
        <div class="pointer-events-none absolute right-3 bottom-3 size-3 border-r border-b border-cyan-300/60" />

        <!-- silueta de la estación -->
        <svg class="pointer-events-none absolute right-4 bottom-0 -z-10 hidden h-[88%] w-auto text-white/[0.09] md:block" viewBox="0 0 420 200" fill="currentColor" aria-hidden="true">
            <rect x="20" y="40" width="300" height="22" rx="4" />
            <rect x="20" y="52" width="300" height="5" fill="#ff9a3c" fill-opacity="0.9" />
            <rect x="70" y="62" width="12" height="128" />
            <rect x="170" y="62" width="12" height="128" />
            <rect x="268" y="62" width="12" height="128" />
            <rect x="105" y="120" width="26" height="70" rx="4" />
            <rect x="215" y="120" width="26" height="70" rx="4" />
            <rect x="330" y="110" width="80" height="80" rx="3" />
            <rect x="344" y="126" width="52" height="30" rx="2" fill="#000" fill-opacity="0.35" />
            <rect x="0" y="190" width="420" height="10" />
        </svg>

        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex min-w-0 items-center gap-4">
                <div v-if="Icon && props.variant === 'page'" class="hidden size-12 shrink-0 items-center justify-center rounded-xl bg-white/10 ring-1 ring-white/20 backdrop-blur sm:flex">
                    <component :is="Icon" class="size-6 text-white" />
                </div>
                <div class="min-w-0 space-y-1">
                    <p v-if="current && props.variant === 'page'" class="tech-label flex items-center gap-2 text-cyan-200/90"><span class="pulse-dot text-cyan-300" />{{ current.group }}</p>
                    <p v-else-if="props.variant === 'welcome'" class="tech-label flex items-center gap-2 text-cyan-200/90"><span class="pulse-dot text-emerald-400" />Sistema en línea · Panel de control</p>
                    <h1 class="font-semibold tracking-tight text-balance" :class="props.variant === 'welcome' ? 'text-3xl md:text-4xl' : 'text-2xl md:text-[1.7rem]'">{{ props.title }}</h1>
                    <p v-if="description" class="max-w-2xl text-sm text-blue-100/80">{{ description }}</p>
                </div>
            </div>
            <div class="hero-actions flex shrink-0 flex-wrap items-center gap-2">
                <slot name="actions" />
            </div>
        </div>
        <slot />
    </header>
</template>

<style scoped>
/* Los botones de la cabecera se adaptan al fondo azul: acción principal naranja, el resto en cristal. */
.hero-actions :deep(.bg-primary),
.hero-actions :deep([class*='from-primary']) {
    background-image: linear-gradient(135deg, #ff9a3c, #f26a1b);
    color: #fff;
    box-shadow: 0 8px 20px -8px rgba(242, 106, 27, 0.7);
}
.hero-actions :deep(.border-input) {
    background: rgba(255, 255, 255, 0.1);
    color: #fff;
    border-color: rgba(255, 255, 255, 0.28);
    backdrop-filter: blur(8px);
}
.hero-actions :deep(.border-input:hover) {
    background: rgba(255, 255, 255, 0.2);
    color: #fff;
}
.hero-actions :deep(.bg-secondary) {
    background: rgba(255, 255, 255, 0.14);
    color: #fff;
}
</style>
