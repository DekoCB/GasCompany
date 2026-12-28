<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import PlantTabs from '@/components/PlantTabs.vue';
import StatCard from '@/components/StatCard.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Table, TableBody, TableCell, TableEmpty, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { usePermissions } from '@/composables/usePermissions';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatMoney, formatQuantity } from '@/lib/format';
import type { BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/vue3';
import { Download } from 'lucide-vue-next';
import { ref } from 'vue';

const props = defineProps<{
    report: {
        date: string;
        glp: { opening: string; received: string; sold: string; merma: string; closing: string; merma_rate: string; counted: string | null; difference: string | null };
        closing: Record<string, string | null> | null;
        sales: {
            id: number; number: string; plate: string | null; customer: string; annulled: boolean; detail: string; kilos: string; total: string;
            price_kg: string | null; payment_type: string; paid: string; balance: string;
        }[];
        cylinders: { id: number; name: string; weight_kg: string; filled_out: string; empties_in: string; empties_sold: string; loaned: string }[];
        collections: { number: string; customer: string; sale: string; cash_amount: string; bank_amount: string; fise_amount: string; bank: string | null; amount: string }[];
        totals: { kilos: string; contado: string; credito: string; sales_total: string; debt: string };
        cashbox: { cash: string; bank: string; fise: string; expenses: string; cash_net: string; income: string };
    };
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Planta GLP', href: '/planta/reporte-diario' }];
const { can } = usePermissions();

const date = ref(props.report.date);
const go = () => router.get(route('plant.report'), { date: date.value }, { preserveState: false });

const c = props.report.closing;
const form = useForm({
    closing_date: props.report.date,
    tank1_start_pct: c?.tank1_start_pct ?? '',
    tank1_end_pct: c?.tank1_end_pct ?? '',
    tank2_start_pct: c?.tank2_start_pct ?? '',
    tank2_end_pct: c?.tank2_end_pct ?? '',
    counted_kg: c?.counted_kg ?? '',
    notes: c?.notes ?? '',
});
const save = () => form.post(route('plant.closing'), { preserveScroll: true });
const exportUrl = (format: string) => route('plant.export', { date: props.report.date, format });
const kg = (v: string | number) => formatQuantity(Number(v));
</script>

<template>
    <Head title="Reporte diario de planta" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageHeader title="Reporte diario de planta" description="Existencia de GLP, ventas por Control Interno, cilindros, cobranzas y caja del día.">
            <template #actions>
                <div v-if="can('plant.export')" class="flex gap-2">
                    <Button variant="outline" as-child><a :href="exportUrl('xlsx')"><Download /> Excel</a></Button>
                    <Button variant="outline" as-child><a :href="exportUrl('pdf')"><Download /> PDF</a></Button>
                </div>
            </template>
        </PageHeader>
        <PlantTabs current="report" />

        <div class="flex items-end gap-3">
            <div class="grid gap-1">
                <Label for="date">Fecha</Label>
                <Input id="date" v-model="date" type="date" @change="go" />
            </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <StatCard label="GLP vendido (kg)" :value="kg(report.totals.kilos)" />
            <StatCard label="Ventas del día" :value="formatMoney(report.totals.sales_total)" />
            <StatCard label="Efectivo en caja" :value="formatMoney(report.cashbox.cash)" />
            <StatCard label="Saldo de deuda de clientes" :value="formatMoney(report.totals.debt)" />
        </div>

        <!-- GLP -->
        <Card>
            <CardContent class="grid gap-4 pt-6">
                <h2 class="text-sm font-medium">Existencia de GLP (kg)</h2>
                <dl class="tabular grid gap-3 text-sm sm:grid-cols-5">
                    <div><dt class="text-muted-foreground">Inicial</dt><dd class="text-lg font-semibold">{{ kg(report.glp.opening) }}</dd></div>
                    <div><dt class="text-muted-foreground">+ Compra</dt><dd class="text-lg font-semibold">{{ kg(report.glp.received) }}</dd></div>
                    <div><dt class="text-muted-foreground">− Vendido</dt><dd class="text-lg font-semibold">{{ kg(report.glp.sold) }}</dd></div>
                    <div><dt class="text-muted-foreground">− Merma ({{ report.glp.merma_rate }} g/kg)</dt><dd class="text-lg font-semibold">{{ kg(report.glp.merma) }}</dd></div>
                    <div><dt class="text-muted-foreground">= Final (calculado)</dt><dd class="text-lg font-semibold text-primary">{{ kg(report.glp.closing) }}</dd></div>
                </dl>
                <p v-if="report.glp.counted !== null" class="tabular text-sm text-muted-foreground">
                    Conteo final: <strong>{{ kg(report.glp.counted) }} kg</strong> · Diferencia:
                    <strong :class="Math.abs(Number(report.glp.difference)) > 0.5 ? 'text-destructive' : ''">{{ kg(report.glp.difference ?? 0) }} kg</strong>
                </p>

                <form v-if="can('plant.create')" class="grid gap-3 border-t pt-4 sm:grid-cols-3 lg:grid-cols-6" @submit.prevent="save">
                    <div class="grid gap-1"><Label for="t1s">Tanque 1 inicial %</Label><Input id="t1s" v-model="form.tank1_start_pct" type="number" step="0.01" min="0" max="100" /></div>
                    <div class="grid gap-1"><Label for="t1e">Tanque 1 final %</Label><Input id="t1e" v-model="form.tank1_end_pct" type="number" step="0.01" min="0" max="100" /></div>
                    <div class="grid gap-1"><Label for="t2s">Tanque 2 inicial %</Label><Input id="t2s" v-model="form.tank2_start_pct" type="number" step="0.01" min="0" max="100" /></div>
                    <div class="grid gap-1"><Label for="t2e">Tanque 2 final %</Label><Input id="t2e" v-model="form.tank2_end_pct" type="number" step="0.01" min="0" max="100" /></div>
                    <div class="grid gap-1"><Label for="cnt">Conteo final (kg)</Label><Input id="cnt" v-model="form.counted_kg" type="number" step="0.001" min="0" /></div>
                    <div class="flex items-end"><Button type="submit" :disabled="form.processing">Guardar lecturas</Button></div>
                </form>
                <p v-if="c && (c.tank1_end_pct || c.tank2_end_pct)" class="text-xs text-muted-foreground">
                    Lecturas guardadas: T1 {{ c.tank1_start_pct ?? '–' }}% → {{ c.tank1_end_pct ?? '–' }}% · T2 {{ c.tank2_start_pct ?? '–' }}% → {{ c.tank2_end_pct ?? '–' }}%
                </p>
            </CardContent>
        </Card>

        <!-- Ventas / CI -->
        <Card>
            <CardContent class="pt-6"><h2 class="text-sm font-medium">Ventas del día (Control Interno)</h2></CardContent>
            <Table>
                <TableHeader>
                    <TableRow class="hover:bg-transparent">
                        <TableHead>CI / N.º</TableHead><TableHead>Placa</TableHead><TableHead>Cliente</TableHead><TableHead>Balones</TableHead>
                        <TableHead class="text-right">GLP kg</TableHead><TableHead class="text-right">P.V. S/kg</TableHead><TableHead class="text-right">Importe</TableHead>
                        <TableHead>Condición</TableHead><TableHead class="text-right">Pagó</TableHead><TableHead class="text-right">Saldo</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableEmpty v-if="report.sales.length === 0" :colspan="10" />
                    <TableRow v-for="s in report.sales" :key="s.id" :class="s.annulled ? 'opacity-50 line-through' : ''">
                        <TableCell class="tabular font-medium">{{ s.number }}</TableCell>
                        <TableCell class="font-mono text-xs">{{ s.plate }}</TableCell>
                        <TableCell>{{ s.customer }}</TableCell>
                        <TableCell class="text-muted-foreground">{{ s.detail }}</TableCell>
                        <TableCell class="tabular text-right">{{ kg(s.kilos) }}</TableCell>
                        <TableCell class="tabular text-right">{{ s.price_kg ? Number(s.price_kg).toFixed(3) : '' }}</TableCell>
                        <TableCell class="tabular text-right font-medium">{{ formatMoney(s.total) }}</TableCell>
                        <TableCell><Badge :variant="s.payment_type === 'cash' ? 'success' : 'secondary'">{{ s.payment_type === 'cash' ? 'Contado' : 'Crédito' }}</Badge></TableCell>
                        <TableCell class="tabular text-right">{{ formatMoney(s.paid) }}</TableCell>
                        <TableCell class="tabular text-right" :class="Number(s.balance) > 0 ? 'font-semibold text-destructive' : ''">{{ formatMoney(s.balance) }}</TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </Card>

        <div class="grid gap-4 lg:grid-cols-2">
            <!-- Cilindros -->
            <Card>
                <CardContent class="pt-6"><h2 class="text-sm font-medium">Cilindros del día</h2></CardContent>
                <Table>
                    <TableHeader>
                        <TableRow class="hover:bg-transparent">
                            <TableHead>Tipo</TableHead><TableHead class="text-right">Llenos salida</TableHead><TableHead class="text-right">Vacíos entrada</TableHead>
                            <TableHead class="text-right">Bal. vend.</TableHead><TableHead class="text-right">Bal. falta</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableEmpty v-if="report.cylinders.length === 0" :colspan="5" />
                        <TableRow v-for="cy in report.cylinders" :key="cy.id">
                            <TableCell class="font-medium">{{ cy.name }}</TableCell>
                            <TableCell class="tabular text-right">{{ kg(cy.filled_out) }}</TableCell>
                            <TableCell class="tabular text-right">{{ cy.empties_in }}</TableCell>
                            <TableCell class="tabular text-right">{{ cy.empties_sold }}</TableCell>
                            <TableCell class="tabular text-right">{{ cy.loaned }}</TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </Card>

            <!-- Caja -->
            <Card>
                <CardContent class="grid gap-2 pt-6 text-sm">
                    <h2 class="text-sm font-medium">Caja del día</h2>
                    <div class="tabular flex justify-between"><span class="text-muted-foreground">Efectivo (contado + cobranzas)</span><strong>{{ formatMoney(report.cashbox.cash) }}</strong></div>
                    <div class="tabular flex justify-between"><span class="text-muted-foreground">Depósitos / transferencias</span><strong>{{ formatMoney(report.cashbox.bank) }}</strong></div>
                    <div class="tabular flex justify-between"><span class="text-muted-foreground">Vales FISE</span><strong>{{ formatMoney(report.cashbox.fise) }}</strong></div>
                    <div class="tabular flex justify-between border-t pt-2"><span class="text-muted-foreground">Total ingresos</span><strong>{{ formatMoney(report.cashbox.income) }}</strong></div>
                    <div class="tabular flex justify-between"><span class="text-muted-foreground">Egresos (gastos en caja)</span><strong>{{ formatMoney(report.cashbox.expenses) }}</strong></div>
                    <div class="tabular flex justify-between border-t pt-2"><span class="text-muted-foreground">Saldo en efectivo del día</span><strong class="text-primary">{{ formatMoney(report.cashbox.cash_net) }}</strong></div>
                    <div class="tabular flex justify-between text-xs text-muted-foreground"><span>Ventas contado {{ formatMoney(report.totals.contado) }} · crédito {{ formatMoney(report.totals.credito) }}</span></div>
                </CardContent>
            </Card>
        </div>

        <Card>
            <CardContent class="pt-6"><h2 class="text-sm font-medium">Cobranzas del día (comprobantes de caja)</h2></CardContent>
            <Table>
                <TableHeader>
                    <TableRow class="hover:bg-transparent">
                        <TableHead>Comprobante</TableHead><TableHead>Cliente</TableHead><TableHead>Venta</TableHead>
                        <TableHead class="text-right">Efectivo</TableHead><TableHead class="text-right">Banco</TableHead><TableHead class="text-right">FISE</TableHead><TableHead class="text-right">Total</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableEmpty v-if="report.collections.length === 0" :colspan="7" />
                    <TableRow v-for="co in report.collections" :key="co.number">
                        <TableCell class="tabular font-medium">{{ co.number }}</TableCell>
                        <TableCell>{{ co.customer }}</TableCell>
                        <TableCell class="tabular">{{ co.sale }}</TableCell>
                        <TableCell class="tabular text-right">{{ formatMoney(co.cash_amount) }}</TableCell>
                        <TableCell class="tabular text-right">{{ formatMoney(co.bank_amount) }} <span v-if="Number(co.bank_amount) > 0" class="text-xs text-muted-foreground">{{ co.bank }}</span></TableCell>
                        <TableCell class="tabular text-right">{{ formatMoney(co.fise_amount) }}</TableCell>
                        <TableCell class="tabular text-right font-medium">{{ formatMoney(co.amount) }}</TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </Card>
    </AppLayout>
</template>
