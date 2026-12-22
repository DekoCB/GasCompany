<script setup lang="ts">
import { Breadcrumb, BreadcrumbItem, BreadcrumbLink, BreadcrumbList, BreadcrumbPage, BreadcrumbSeparator } from '@/components/ui/breadcrumb';
import ThemeToggle from '@/components/ThemeToggle.vue';
import { SidebarTrigger } from '@/components/ui/sidebar';
import type { BreadcrumbItemType } from '@/types';
import { currency, setCurrency, usdRate } from '@/composables/useCurrency';
import { onBeforeUnmount, onMounted, ref } from 'vue';

withDefaults(
    defineProps<{
        breadcrumbs?: BreadcrumbItemType[];
    }>(),
    { breadcrumbs: () => [] },
);

const clock = ref('');
const tick = () => (clock.value = new Date().toLocaleTimeString('es-PE', { hour12: false }));
let timer: ReturnType<typeof setInterval>;
onMounted(() => {
    tick();
    timer = setInterval(tick, 1000);
});
onBeforeUnmount(() => clearInterval(timer));

const raw = new Intl.DateTimeFormat('es-PE', { weekday: 'long', day: 'numeric', month: 'long' }).format(new Date());
const today = raw.charAt(0).toUpperCase() + raw.slice(1);
</script>

<template>
    <header class="flex h-14 shrink-0 items-center gap-2 border-b border-border/60 bg-background/60 px-4 backdrop-blur-xl md:px-6">
        <div class="flex items-center gap-2">
            <SidebarTrigger class="-ml-1" />
            <template v-if="breadcrumbs.length > 0">
                <Breadcrumb>
                    <BreadcrumbList>
                        <template v-for="(item, index) in breadcrumbs" :key="index">
                            <BreadcrumbItem>
                                <template v-if="index === breadcrumbs.length - 1">
                                    <BreadcrumbPage class="font-medium">{{ item.title }}</BreadcrumbPage>
                                </template>
                                <template v-else>
                                    <BreadcrumbLink :href="item.href">
                                        {{ item.title }}
                                    </BreadcrumbLink>
                                </template>
                            </BreadcrumbItem>
                            <BreadcrumbSeparator v-if="index !== breadcrumbs.length - 1" />
                        </template>
                    </BreadcrumbList>
                </Breadcrumb>
            </template>
        </div>
        <div class="ml-auto flex items-center gap-3">
            <div class="inline-flex items-center rounded-full border border-border/70 bg-card/60 p-0.5 font-mono text-xs" role="group" :title="`Moneda de visualización · 1 US$ = S/ ${usdRate.toFixed(2)}`">
                <button
                    v-for="opt in [{ code: 'PEN', label: 'S/' }, { code: 'USD', label: 'US$' }] as const"
                    :key="opt.code"
                    type="button"
                    class="rounded-full px-2.5 py-1 font-medium transition-colors"
                    :class="currency === opt.code ? 'bg-primary text-primary-foreground shadow-[0_0_14px_-3px_hsl(var(--primary))]' : 'text-muted-foreground hover:text-foreground'"
                    :aria-pressed="currency === opt.code"
                    @click="setCurrency(opt.code)"
                >
                    {{ opt.label }}
                </button>
            </div>
            <span class="tech-label hidden items-center gap-2 rounded-full border border-emerald-500/30 bg-emerald-500/10 px-3 py-1 text-emerald-600 md:inline-flex dark:text-emerald-400"><span class="pulse-dot" />En línea</span>
            <span class="hidden items-center gap-2 rounded-full border border-border/70 bg-card/60 px-3 py-1 font-mono text-xs text-muted-foreground md:inline-flex">{{ today }} <span class="text-foreground tabular-nums">{{ clock }}</span></span>
            <ThemeToggle />
        </div>
    </header>
</template>
