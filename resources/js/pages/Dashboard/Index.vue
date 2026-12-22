<script setup lang="ts">
import BarList from '@/components/BarList.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatCard from '@/components/StatCard.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDate, formatMoney } from '@/lib/format';
import { resolveIcon } from '@/lib/icons';
import type { BreadcrumbItem, SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { Landmark, HandCoins, PackageMinus, Plus, TrendingUp, Truck, UserPlus, Wallet } from 'lucide-vue-next';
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

const canSell = computed(() => shortcuts.value.some((i) => i.href === '/ventas'));
const canAddCustomer = computed(() => shortcuts.value.some((i) => i.href === '/clientes'));
const hour = new Date().getHours();
const greeting = hour < 12 ? 'Buenos días, este es el resumen de tu operación.' : hour < 19 ? 'Buenas tardes, este es el resumen de tu operación.' : 'Buenas noches, este es el resumen de tu operación.';

const maxSale = computed(() => Math.max(1, ...(props.kpis.sales?.series ?? []).map((d) => Number(d.total))));
const hasKpis = computed(() => Object.keys(props.kpis).length > 0);
</script>

<template>
    <Head title="Dashboard" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageHeader variant="welcome" :title="`Hola, ${user.name.split(' ')[0]}`" :description="`${greeting} ${user.roles?.length ? '· ' + user.roles.join(', ') : ''}`">
            <template #actions>
                <Button v-if="canSell" as-child><Link href="/ventas/crear"><Plus /> Nueva venta</Link></Button>
                <Button v-if="canAddCustomer" variant="outline" as-child><Link href="/clientes/crear"><UserPlus /> Nuevo cliente</Link></Button>
            </template>
        </PageHeader>

        <div v-if="hasKpis" class="grid grid-cols-[repeat(auto-fit,minmax(250px,1fr))] gap-4">
            <StatCard v-if="kpis.sales" label="Ventas de hoy" :value="formatMoney(kpis.sales.today)" :icon="TrendingUp" tone="blue">
                <p class="tabular mt-1 text-xs text-muted-foreground">Mes: {{ formatMoney(kpis.sales.month) }}</p>
                <p v-if="kpis.sales.change !== null" class="tabular text-xs font-medium" :class="kpis.sales.change >= 0 ? 'text-success' : 'text-destructive'">
                    {{ kpis.sales.change >= 0 ? '▲' : '▼' }} {{ Math.abs(kpis.sales.change) }} % vs. mes anterior
                </p>
            </StatCard>
            <StatCard v-if="kpis.collections" label="Cobrado en el mes" :value="formatMoney(kpis.collections.month)" :icon="HandCoins" tone="green" />
            <StatCard v-if="kpis.receivables" label="Por cobrar" :value="formatMoney(kpis.receivables.pending)" :icon="Wallet" tone="orange">
                <p class="tabular mt-1 text-xs" :class="Number(kpis.receivables.overdue) > 0 ? 'font-medium text-destructive' : 'text-muted-foreground'">
                    Vencido: {{ formatMoney(kpis.receivables.overdue) }}
                </p>
            </StatCard>
            <StatCard v-if="kpis.payables !== undefined" label="Por pagar a proveedores" :value="formatMoney(kpis.payables)" :icon="Truck" tone="violet" />
            <StatCard v-if="kpis.stock" label="Productos bajo el mínimo" :value="kpis.stock.low" :alert="kpis.stock.low > 0" :icon="PackageMinus" tone="teal" />
            <StatCard v-if="kpis.cash" label="Caja" :value="kpis.cash.open ? 'Abierta' : 'Cerrada'" :icon="Landmark" :tone="kpis.cash.open ? 'green' : 'red'" />
        </div>

        <Card v-if="kpis.sales">
            <CardHeader><CardTitle>Ventas de los últimos 30 días</CardTitle></CardHeader>
            <CardContent>
                <ul class="flex h-48 items-end gap-1 border-b border-border/60 [background-image:repeating-linear-gradient(to_top,transparent_0,transparent_calc(25%-1px),hsl(var(--border)/0.5)_calc(25%-1px),hsl(var(--border)/0.5)_25%)]" aria-label="Ventas por día">
                    <li v-for="(d, i) in kpis.sales.series" :key="d.date" class="flex h-full min-w-0 flex-1 flex-col items-center justify-end gap-1">
                        <div
                            class="w-full origin-bottom rounded-t-sm border-t-2 border-cyan-300 bg-gradient-to-t from-primary/70 to-cyan-400/90 shadow-[0_0_14px_hsl(190_95%_55%/0.35)] transition-all hover:brightness-125"
                            :style="{ height: `${Math.max(1, (Number(d.total) / maxSale) * 100)}%`, animation: `grow-y 0.7s ${i * 18}ms cubic-bezier(0.2,0.7,0.2,1) both` }"
                            :title="`${formatDate(d.date)}: ${formatMoney(d.total)}`"
                        />
                        <span class="h-3 text-[10px] whitespace-nowrap text-muted-foreground">{{ i % 5 === 4 ? formatDate(d.date).slice(0, 6) : '' }}</span>
                    </li>
                </ul>
            </CardContent>
        </Card>

        <div class="grid gap-4 lg:grid-cols-3">
            <Card v-if="kpis.top_products">
                <CardHeader><CardTitle>Productos más vendidos (30 días)</CardTitle></CardHeader>
                <CardContent><BarList :items="kpis.top_products" /></CardContent>
            </Card>
            <Card v-if="kpis.top_debtors">
                <CardHeader><CardTitle>Clientes que más deben</CardTitle></CardHeader>
                <CardContent><BarList :items="kpis.top_debtors" /></CardContent>
            </Card>
            <Card v-if="kpis.payment_mix">
                <CardHeader><CardTitle>Contado y crédito (30 días)</CardTitle></CardHeader>
                <CardContent><BarList :items="kpis.payment_mix" /></CardContent>
            </Card>
        </div>

        <div v-if="shortcuts.length" class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            <Link v-for="item in shortcuts" :key="item.key" :href="item.href" class="group focus-visible:outline-hidden">
                <Card class="h-full transition-all duration-300 group-hover:-translate-y-0.5 group-hover:border-primary/50 group-hover:shadow-lg group-focus-visible:ring-2 group-focus-visible:ring-ring">
                    <CardHeader class="flex-row items-center gap-3 space-y-0">
                        <div class="flex size-11 items-center justify-center rounded-xl bg-gradient-to-br from-blue-500 to-indigo-600 text-white shadow-md ring-1 ring-white/20">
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
