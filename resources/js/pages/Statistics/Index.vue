<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import StatCard from '@/components/StatCard.vue';
import TrendChart from '@/components/TrendChart.vue';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { Table, TableBody, TableCell, TableEmpty, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDate, formatMoney, formatQuantity } from '@/lib/format';
import type { BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/vue3';
import { Lock } from 'lucide-vue-next';
import { computed, reactive, ref } from 'vue';

const props = defineProps<{
    filters: { from: string; to: string; group: 'day' | 'week' | 'month'; customer: string };
    data: {
        periods: string[];
        group: string;
        trends: Record<'kilos' | 'cash_sales' | 'credit_sales' | 'collections' | 'debt' | 'cash_income' | 'cash_expense' | 'cash_balance', number[]> & { price_per_kg: (number | null)[] };
        customers: {
            top: { id: number; name: string; kilos: number; amount: number }[];
            top_series: { label: string; data: number[] }[];
            variation: { customer: string; first: number; second: number; change: number | null; lost: boolean }[];
            types: { label: string; data: number[]; units: number }[];
            containers: { loans: number[]; returns: number[]; balance: number[]; return_rate: number | null };
        };
        merma: {
            rate: number; existence: number[]; received: number[]; sold: number[]; merma: number[];
            totals: { sold: number; received: number; merma: number };
            differences: { date: string; counted: number; calculated: number; difference: number; pct: number | null }[];
        };
    };
    forecast: {
        months_available: number; min_months: number; first_sale: string | null; ready: boolean;
        monthly_kilos: { month: string; kilos: number }[];
        analyses: { key: string; title: string; description: string; min_months: number; implemented: boolean; enough_data: boolean }[];
    };
    customers: { id: number; name: string }[];
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Estadísticas', href: '/estadisticas' }];

const tabs = [
    { key: 'trends', label: 'Tendencias' },
    { key: 'customers', label: 'Clientes y balones' },
    { key: 'merma', label: 'Merma y existencia' },
    { key: 'forecast', label: 'Proyecciones' },
] as const;
const tab = ref<(typeof tabs)[number]['key']>('trends');

const f = reactive({ ...props.filters });
const apply = () => router.get(route('statistics.index'), { from: f.from, to: f.to, group: f.group, customer: f.customer || undefined }, { preserveState: true, preserveScroll: true });
const preset = (days: number) => {
    const to = new Date(Date.now() - new Date().getTimezoneOffset() * 60000);
    const from = new Date(to.getTime() - days * 86400000);
    f.to = to.toISOString().slice(0, 10);
    f.from = from.toISOString().slice(0, 10);
    f.group = days > 400 ? 'month' : days > 90 ? 'week' : 'day';
    apply();
};

const d = computed(() => props.data);
const labels = computed(() => d.value.periods);
const sum = (a: number[]) => a.reduce((s, v) => s + v, 0);
const nonZeroAvg = (a: (number | null)[]) => {
    const v = a.filter((x): x is number => x !== null && x > 0);
    return v.length ? sum(v) / v.length : 0;
};
const unitsLabel = computed(() => ({ day: 'por día', week: 'por semana', month: 'por mes' })[d.value.group as 'day']);
const lastNonZero = (a: number[]) => [...a].reverse().find((x) => x !== 0) ?? 0;
const maxVar = computed(() => Math.max(1, ...d.value.customers.variation.map((v) => Math.abs(v.second - v.first))));
const progress = computed(() => Math.min(100, Math.round((props.forecast.months_available / props.forecast.min_months) * 100)));
const diffAlert = (x: { pct: number | null }) => x.pct !== null && Math.abs(x.pct) > 1;
</script>

<template>
    <Head title="Estadísticas" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageHeader title="Estadísticas" description="Curvas de ventas, cobranzas, existencia de GLP, clientes, balones y merma." />

        <Card>
            <CardContent class="grid gap-3 pt-6 sm:grid-cols-2 lg:grid-cols-6">
                <div class="grid gap-1"><Label for="s-from">Desde</Label><Input id="s-from" v-model="f.from" type="date" @change="apply" /></div>
                <div class="grid gap-1"><Label for="s-to">Hasta</Label><Input id="s-to" v-model="f.to" type="date" @change="apply" /></div>
                <div class="grid gap-1">
                    <Label for="s-group">Agrupar</Label>
                    <NativeSelect id="s-group" v-model="f.group" @update:model-value="apply">
                        <option value="day">Por día</option>
                        <option value="week">Por semana</option>
                        <option value="month">Por mes</option>
                    </NativeSelect>
                </div>
                <div class="grid gap-1 lg:col-span-2">
                    <Label for="s-cus">Cliente (ventas y balones)</Label>
                    <NativeSelect id="s-cus" v-model="f.customer" @update:model-value="apply">
                        <option value="">Todos los clientes</option>
                        <option v-for="c in customers" :key="c.id" :value="String(c.id)">{{ c.name }}</option>
                    </NativeSelect>
                </div>
                <div class="flex flex-wrap items-end gap-1">
                    <button v-for="p in [{ l: '30 d', n: 30 }, { l: '90 d', n: 90 }, { l: '1 año', n: 365 }]" :key="p.n" type="button" class="rounded-md border px-2.5 py-2 text-xs font-medium hover:bg-muted" @click="preset(p.n)">{{ p.l }}</button>
                </div>
            </CardContent>
        </Card>

        <nav class="flex gap-1 overflow-x-auto border-b" aria-label="Secciones de estadísticas">
            <button
                v-for="t in tabs"
                :key="t.key"
                type="button"
                class="-mb-px border-b-2 px-4 py-2 text-sm font-medium whitespace-nowrap transition-colors"
                :class="tab === t.key ? 'border-primary text-foreground' : 'border-transparent text-muted-foreground hover:text-foreground'"
                @click="tab = t.key"
            >
                {{ t.label }}
            </button>
        </nav>

        <!-- 1. TENDENCIAS -->
        <template v-if="tab === 'trends'">
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <StatCard label="GLP vendido" :value="`${formatQuantity(sum(d.trends.kilos))} kg`" />
                <StatCard label="Ventas del período" :value="formatMoney(sum(d.trends.cash_sales) + sum(d.trends.credit_sales))" />
                <StatCard label="Cobranzas del período" :value="formatMoney(sum(d.trends.collections))" />
                <StatCard label="Saldo de deuda al cierre" :value="formatMoney(lastNonZero(d.trends.debt))" />
            </div>
            <div class="grid gap-4 xl:grid-cols-2">
                <Card>
                    <CardHeader><CardTitle>Kilos de GLP vendidos ({{ unitsLabel }})</CardTitle></CardHeader>
                    <CardContent><TrendChart :labels="labels" :series="[{ label: 'Kilos', data: d.trends.kilos, fill: true }]" unit="kg" /></CardContent>
                </Card>
                <Card>
                    <CardHeader><CardTitle>Precio promedio por kilo</CardTitle></CardHeader>
                    <CardContent>
                        <TrendChart :labels="labels" :series="[{ label: 'S/ por kg', data: d.trends.price_per_kg, color: '#f97316' }]" unit="price" />
                        <p class="mt-2 text-xs text-muted-foreground">Promedio de los períodos con venta: {{ formatMoney(nonZeroAvg(d.trends.price_per_kg)) }} por kg.</p>
                    </CardContent>
                </Card>
                <Card>
                    <CardHeader><CardTitle>Importe vendido: contado y crédito</CardTitle></CardHeader>
                    <CardContent>
                        <TrendChart :labels="labels" stacked bar unit="money" :series="[{ label: 'Contado', data: d.trends.cash_sales, color: '#22c55e' }, { label: 'Crédito', data: d.trends.credit_sales, color: '#a78bfa' }]" />
                    </CardContent>
                </Card>
                <Card>
                    <CardHeader><CardTitle>Cobranzas y saldo de deuda</CardTitle></CardHeader>
                    <CardContent>
                        <TrendChart :labels="labels" unit="money" :series="[{ label: 'Cobranzas del período', data: d.trends.collections, color: '#22c55e' }, { label: 'Saldo de deuda', data: d.trends.debt, color: '#f43f5e' }]" />
                    </CardContent>
                </Card>
                <Card class="xl:col-span-2">
                    <CardHeader><CardTitle>Caja: ingresos en efectivo, egresos y saldo acumulado</CardTitle></CardHeader>
                    <CardContent>
                        <TrendChart :labels="labels" unit="money" :series="[{ label: 'Ingresos en efectivo', data: d.trends.cash_income, color: '#22c55e' }, { label: 'Egresos', data: d.trends.cash_expense, color: '#f43f5e' }, { label: 'Saldo acumulado', data: d.trends.cash_balance, color: '#38bdf8', fill: true }]" />
                        <p class="mt-2 text-xs text-muted-foreground">El saldo acumulado parte de cero al inicio del rango elegido; considera ventas al contado, cobranzas en efectivo y gastos de caja.</p>
                    </CardContent>
                </Card>
            </div>
        </template>

        <!-- 2. CLIENTES Y BALONES -->
        <template v-else-if="tab === 'customers'">
            <div class="grid gap-4 xl:grid-cols-2">
                <Card>
                    <CardHeader><CardTitle>Consumo de los 5 mayores clientes (kg)</CardTitle></CardHeader>
                    <CardContent><TrendChart :labels="labels" unit="kg" :series="d.customers.top_series" /></CardContent>
                </Card>
                <Card>
                    <CardHeader><CardTitle>Balones por tipo (unidades)</CardTitle></CardHeader>
                    <CardContent><TrendChart :labels="labels" unit="num" :series="d.customers.types.map((t) => ({ label: t.label, data: t.data }))" /></CardContent>
                </Card>
            </div>

            <div class="grid gap-4 xl:grid-cols-2">
                <Card>
                    <CardHeader><CardTitle>Ranking de clientes (kilos del período)</CardTitle></CardHeader>
                    <Table>
                        <TableHeader><TableRow class="hover:bg-transparent"><TableHead>#</TableHead><TableHead>Cliente</TableHead><TableHead class="text-right">Kilos</TableHead><TableHead class="text-right">Importe</TableHead></TableRow></TableHeader>
                        <TableBody>
                            <TableEmpty v-if="d.customers.top.length === 0" :colspan="4" />
                            <TableRow v-for="(c, i) in d.customers.top" :key="c.id">
                                <TableCell class="tabular text-muted-foreground">{{ i + 1 }}</TableCell>
                                <TableCell class="font-medium">{{ c.name }}</TableCell>
                                <TableCell class="tabular text-right">{{ formatQuantity(c.kilos) }}</TableCell>
                                <TableCell class="tabular text-right">{{ formatMoney(c.amount) }}</TableCell>
                            </TableRow>
                        </TableBody>
                    </Table>
                </Card>
                <Card>
                    <CardHeader><CardTitle>Quién sube y quién cae (1.ª mitad vs 2.ª mitad del rango)</CardTitle></CardHeader>
                    <CardContent class="grid gap-2">
                        <p v-if="d.customers.variation.length === 0" class="text-sm text-muted-foreground">Sin ventas en el período.</p>
                        <div v-for="v in d.customers.variation" :key="v.customer" class="grid gap-1 text-sm">
                            <div class="flex items-center justify-between gap-2">
                                <span class="truncate font-medium">{{ v.customer }}</span>
                                <span class="tabular shrink-0 text-xs" :class="v.second >= v.first ? 'text-emerald-600 dark:text-emerald-400' : 'text-destructive'">
                                    {{ formatQuantity(v.first) }} → {{ formatQuantity(v.second) }} kg
                                    <template v-if="v.change !== null">({{ v.change > 0 ? '+' : '' }}{{ v.change }}%)</template>
                                    <Badge v-if="v.lost" variant="destructive" class="ml-1">dejó de comprar</Badge>
                                </span>
                            </div>
                            <div class="h-1.5 rounded-full bg-muted">
                                <div class="h-full rounded-full" :class="v.second >= v.first ? 'bg-emerald-500' : 'bg-destructive'" :style="{ width: `${Math.max(3, (Math.abs(v.second - v.first) / maxVar) * 100)}%` }" />
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <Card>
                <CardHeader><CardTitle>Rotación de envases: préstamos, devoluciones y saldo en poder de clientes</CardTitle></CardHeader>
                <CardContent>
                    <TrendChart :labels="labels" unit="num" :series="[{ label: 'Prestados', data: d.customers.containers.loans, color: '#f97316' }, { label: 'Devueltos', data: d.customers.containers.returns, color: '#22c55e' }, { label: 'Saldo en poder de clientes', data: d.customers.containers.balance, color: '#a78bfa', fill: true }]" />
                    <p class="mt-2 text-xs text-muted-foreground">
                        <template v-if="d.customers.containers.return_rate !== null">Se devolvió el {{ d.customers.containers.return_rate }}% de lo prestado en el período.</template>
                        <template v-else>No hubo préstamos de envases en el período.</template>
                    </p>
                </CardContent>
            </Card>
        </template>

        <!-- 3. MERMA Y EXISTENCIA -->
        <template v-else-if="tab === 'merma'">
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <StatCard label="GLP recibido" :value="`${formatQuantity(d.merma.totals.received)} kg`" />
                <StatCard label="GLP vendido" :value="`${formatQuantity(d.merma.totals.sold)} kg`" />
                <StatCard :label="`Merma teórica (${d.merma.rate} g/kg)`" :value="`${formatQuantity(d.merma.totals.merma)} kg`" />
                <StatCard label="Existencia al cierre" :value="`${formatQuantity(lastNonZero(d.merma.existence))} kg`" />
            </div>
            <div class="grid gap-4 xl:grid-cols-2">
                <Card>
                    <CardHeader><CardTitle>Existencia de GLP en tanques (kg)</CardTitle></CardHeader>
                    <CardContent><TrendChart :labels="labels" unit="kg" :series="[{ label: 'Existencia calculada', data: d.merma.existence, color: '#38bdf8', fill: true }]" /></CardContent>
                </Card>
                <Card>
                    <CardHeader><CardTitle>Compras frente a ventas (kg)</CardTitle></CardHeader>
                    <CardContent><TrendChart :labels="labels" unit="kg" bar :series="[{ label: 'Recibido', data: d.merma.received, color: '#22c55e' }, { label: 'Vendido', data: d.merma.sold, color: '#f97316' }]" /></CardContent>
                </Card>
                <Card>
                    <CardHeader><CardTitle>Merma teórica por período (kg)</CardTitle></CardHeader>
                    <CardContent><TrendChart :labels="labels" unit="kg" :series="[{ label: 'Merma', data: d.merma.merma, color: '#f43f5e', fill: true }]" /></CardContent>
                </Card>
                <Card>
                    <CardHeader><CardTitle>Conteo final frente a lo calculado</CardTitle></CardHeader>
                    <Table>
                        <TableHeader>
                            <TableRow class="hover:bg-transparent">
                                <TableHead>Fecha</TableHead><TableHead class="text-right">Calculado</TableHead><TableHead class="text-right">Contado</TableHead><TableHead class="text-right">Diferencia</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow v-if="d.merma.differences.length === 0" class="hover:bg-transparent">
                                <TableCell :colspan="4" class="py-6 text-center text-sm text-muted-foreground">
                                    Aún no hay conteos finales en este período. Se registran en Planta GLP → Reporte diario.
                                </TableCell>
                            </TableRow>
                            <TableRow v-for="x in d.merma.differences" :key="x.date">
                                <TableCell class="tabular">{{ formatDate(x.date) }}</TableCell>
                                <TableCell class="tabular text-right">{{ formatQuantity(x.calculated) }}</TableCell>
                                <TableCell class="tabular text-right">{{ formatQuantity(x.counted) }}</TableCell>
                                <TableCell class="tabular text-right font-semibold" :class="diffAlert(x) ? 'text-destructive' : ''">
                                    {{ x.difference > 0 ? '+' : '' }}{{ formatQuantity(x.difference) }} kg <span v-if="x.pct !== null" class="text-xs font-normal">({{ x.pct }}%)</span>
                                </TableCell>
                            </TableRow>
                        </TableBody>
                    </Table>
                </Card>
            </div>
            <p class="text-xs text-muted-foreground">Una diferencia mayor al 1% de la existencia aparece en rojo: puede indicar fuga, error de conteo o una venta sin registrar.</p>
        </template>

        <!-- 4. PROYECCIONES (entorno preparado) -->
        <template v-else>
            <Card>
                <CardContent class="grid gap-4 pt-6">
                    <div class="flex items-start gap-3">
                        <div class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-muted"><Lock class="size-5 text-muted-foreground" /></div>
                        <div>
                            <h2 class="text-base font-semibold">Disponible cuando haya más historial</h2>
                            <p class="text-sm text-muted-foreground">
                                Un pronóstico con pocos meses de datos puede inducir a error. El sistema ya recolecta lo necesario y activará estos análisis
                                cuando haya al menos {{ forecast.min_months }} meses de ventas (se puede cambiar en Configuración → parámetros).
                            </p>
                        </div>
                    </div>
                    <div>
                        <div class="mb-1 flex justify-between text-xs text-muted-foreground">
                            <span>Historial acumulado: {{ forecast.months_available }} de {{ forecast.min_months }} meses</span>
                            <span>{{ progress }}%</span>
                        </div>
                        <div class="h-2 overflow-hidden rounded-full bg-muted"><div class="h-full rounded-full bg-primary transition-all" :style="{ width: `${progress}%` }" /></div>
                        <p v-if="forecast.first_sale" class="mt-1 text-xs text-muted-foreground">Primera venta registrada: {{ formatDate(forecast.first_sale) }}.</p>
                    </div>
                </CardContent>
            </Card>

            <div class="grid gap-4 md:grid-cols-2">
                <Card v-for="a in forecast.analyses" :key="a.key" :class="a.implemented ? '' : 'opacity-80'">
                    <CardContent class="grid gap-2 pt-6">
                        <div class="flex items-center justify-between gap-2">
                            <h3 class="font-medium">{{ a.title }}</h3>
                            <Badge :variant="a.implemented ? 'success' : 'secondary'">{{ a.implemented ? 'Activo' : a.enough_data ? 'Datos suficientes · por desarrollar' : 'Pendiente de datos' }}</Badge>
                        </div>
                        <p class="text-sm text-muted-foreground">{{ a.description }}</p>
                        <p class="text-xs text-muted-foreground">Requiere al menos {{ a.min_months }} meses de historial.</p>
                    </CardContent>
                </Card>
            </div>

            <Card v-if="forecast.monthly_kilos.length > 1">
                <CardHeader><CardTitle>Historial mensual de kilos (base de los futuros análisis)</CardTitle></CardHeader>
                <CardContent>
                    <TrendChart :labels="forecast.monthly_kilos.map((m) => m.month + '-01')" unit="kg" bar :series="[{ label: 'Kilos por mes', data: forecast.monthly_kilos.map((m) => m.kilos), color: '#38bdf8' }]" />
                </CardContent>
            </Card>
        </template>
    </AppLayout>
</template>
