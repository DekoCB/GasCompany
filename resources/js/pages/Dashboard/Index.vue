<script setup lang="ts">
import BarList from '@/components/BarList.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDate, formatMoney } from '@/lib/format';
import { resolveIcon } from '@/lib/icons';
import type { BreadcrumbItem, SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

interface Kpis {
    sales?: { today: string; month: string; previous: string; change: number | null; series: { date: string; total: string }[] };
    top_products?: { label: string; value: number }[];
    top_debtors?: { label: string; value: number }[];
    payment_mix?: { label: string; value: number }[];
    payables?: string;
    collections?: { month: string };
    receivables?: { pending: string; overdue: string };
    stock?: { low: number };
    cash?: { open: boolean };
}
const props = defineProps<{ kpis: Kpis }>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Dashboard', href: '/dashboard' }];

const page = usePage<SharedData>();
const user = computed(() => page.props.auth.user);

// Accesos rápidos: los módulos disponibles para este usuario (sin repetir el propio dashboard).
const shortcuts = computed(() =>
    page.props.navigation.flatMap((group) => group.items.map((item) => ({ ...item, group: group.label }))).filter((item) => item.key !== 'dashboard'),
);

const maxSale = computed(() => Math.max(1, ...(props.kpis.sales?.series ?? []).map((d) => Number(d.total))));
const hasKpis = computed(() => Object.keys(props.kpis).length > 0);
</script>

<template>
    <Head title="Dashboard" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageHeader :title="`Hola, ${user.name}`" :description="user.roles?.length ? `Rol: ${user.roles.join(', ')}` : 'Bienvenido al sistema'" />

        <div v-if="hasKpis" class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <Card v-if="kpis.sales">
                <CardContent class="pt-6">
                    <p class="text-sm text-muted-foreground">Ventas de hoy</p>
                    <p class="tabular text-2xl font-semibold">{{ formatMoney(kpis.sales.today) }}</p>
                    <p class="tabular text-xs text-muted-foreground">Mes: {{ formatMoney(kpis.sales.month) }}</p>
                    <p v-if="kpis.sales.change !== null" class="tabular text-xs" :class="kpis.sales.change >= 0 ? 'text-success' : 'text-destructive'">
                        {{ kpis.sales.change >= 0 ? '▲' : '▼' }} {{ Math.abs(kpis.sales.change) }} % vs. mes anterior
                    </p>
                </CardContent>
            </Card>
            <Card v-if="kpis.collections">
                <CardContent class="pt-6">
                    <p class="text-sm text-muted-foreground">Cobrado en el mes</p>
                    <p class="tabular text-2xl font-semibold">{{ formatMoney(kpis.collections.month) }}</p>
                </CardContent>
            </Card>
            <Card v-if="kpis.receivables">
                <CardContent class="pt-6">
                    <p class="text-sm text-muted-foreground">Por cobrar</p>
                    <p class="tabular text-2xl font-semibold">{{ formatMoney(kpis.receivables.pending) }}</p>
                    <p class="tabular text-xs" :class="Number(kpis.receivables.overdue) > 0 ? 'text-destructive' : 'text-muted-foreground'">
                        Vencido: {{ formatMoney(kpis.receivables.overdue) }}
                    </p>
                </CardContent>
            </Card>
            <Card v-if="kpis.payables !== undefined">
                <CardContent class="pt-6">
                    <p class="text-sm text-muted-foreground">Por pagar a proveedores</p>
                    <p class="tabular text-2xl font-semibold">{{ formatMoney(kpis.payables) }}</p>
                </CardContent>
            </Card>
            <Card v-if="kpis.stock">
                <CardContent class="pt-6">
                    <p class="text-sm text-muted-foreground">Productos bajo el mínimo</p>
                    <p class="tabular text-2xl font-semibold" :class="kpis.stock.low > 0 ? 'text-destructive' : ''">{{ kpis.stock.low }}</p>
                </CardContent>
            </Card>
            <Card v-if="kpis.cash">
                <CardContent class="pt-6">
                    <p class="text-sm text-muted-foreground">Caja</p>
                    <p class="text-2xl font-semibold">{{ kpis.cash.open ? 'Abierta' : 'Cerrada' }}</p>
                </CardContent>
            </Card>
        </div>

        <Card v-if="kpis.sales">
            <CardHeader><CardTitle class="text-base">Ventas de los últimos 30 días</CardTitle></CardHeader>
            <CardContent>
                <ul class="flex h-48 items-end gap-1" aria-label="Ventas por día">
                    <li v-for="(d, i) in kpis.sales.series" :key="d.date" class="flex h-full min-w-0 flex-1 flex-col items-center justify-end gap-1">
                        <div
                            class="w-full rounded-t bg-primary transition-opacity hover:opacity-70"
                            :style="{ height: `${Math.max(1, (Number(d.total) / maxSale) * 100)}%` }"
                            :title="`${formatDate(d.date)}: ${formatMoney(d.total)}`"
                        />
                        <span class="h-3 text-[10px] whitespace-nowrap text-muted-foreground">{{ i % 5 === 4 ? formatDate(d.date).slice(0, 6) : '' }}</span>
                    </li>
                </ul>
            </CardContent>
        </Card>

        <div class="grid gap-4 lg:grid-cols-3">
            <Card v-if="kpis.top_products">
                <CardHeader><CardTitle class="text-base">Productos más vendidos (30 días)</CardTitle></CardHeader>
                <CardContent><BarList :items="kpis.top_products" /></CardContent>
            </Card>
            <Card v-if="kpis.top_debtors">
                <CardHeader><CardTitle class="text-base">Clientes que más deben</CardTitle></CardHeader>
                <CardContent><BarList :items="kpis.top_debtors" /></CardContent>
            </Card>
            <Card v-if="kpis.payment_mix">
                <CardHeader><CardTitle class="text-base">Contado y crédito (30 días)</CardTitle></CardHeader>
                <CardContent><BarList :items="kpis.payment_mix" /></CardContent>
            </Card>
        </div>

        <div v-if="shortcuts.length" class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            <Link v-for="item in shortcuts" :key="item.key" :href="item.href" class="group focus-visible:outline-hidden">
                <Card class="h-full transition-colors group-hover:border-primary/50 group-focus-visible:ring-2 group-focus-visible:ring-ring">
                    <CardHeader class="flex-row items-center gap-3 space-y-0">
                        <div class="flex size-10 items-center justify-center rounded-lg bg-primary/10 text-primary">
                            <component :is="resolveIcon(item.icon)" class="size-5" />
                        </div>
                        <div>
                            <CardTitle class="text-base">{{ item.title }}</CardTitle>
                            <CardDescription>{{ item.group }}</CardDescription>
                        </div>
                    </CardHeader>
                </Card>
            </Link>
        </div>

        <Card v-else>
            <CardContent class="py-10 text-center text-sm text-muted-foreground">
                Tu usuario aún no tiene módulos asignados. Solicita acceso a un administrador.
            </CardContent>
        </Card>
    </AppLayout>
</template>
