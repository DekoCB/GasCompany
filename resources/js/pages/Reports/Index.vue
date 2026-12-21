<script setup lang="ts">
import BarList from '@/components/BarList.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { Table, TableBody, TableCell, TableEmpty, TableFooter, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { usePermissions } from '@/composables/usePermissions';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDate, formatMoney } from '@/lib/format';
import type { BreadcrumbItem, SelectOption } from '@/types';
import { Head, router } from '@inertiajs/vue3';
import { Download } from 'lucide-vue-next';
import { reactive } from 'vue';

const props = defineProps<{
    types: SelectOption[];
    filters: { type: string; from: string; to: string };
    report: {
        columns: Record<string, string>;
        rows: Record<string, string>[];
        totals: Record<string, string>;
        chart: { label: string; value: number }[];
    };
    dated: string[];
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Reportes', href: '/reportes' }];
const { can } = usePermissions();
const f = reactive({ ...props.filters });
const usesDates = () => props.dated.includes(f.type);

// Columnas monetarias: se formatean como dinero y se alinean a la derecha.
const moneyKeys = ['total', 'amount', 'pending', 'overdue', 'cost', 'margin'];
const isMoney = (key: string) => moneyKeys.includes(key);
const isNumber = (key: string) => isMoney(key) || ['quantity', 'min_stock', 'percent'].includes(key);
const show = (key: string, value: string) => (isMoney(key) ? formatMoney(value) : /^\d{4}-\d{2}-\d{2}$/.test(value) ? formatDate(value) : value);

const run = () => router.get(route('reports.index'), { ...f }, { preserveState: true, preserveScroll: true });
const exportUrl = (format: string) => route('reports.export', { ...f, format });
</script>

<template>
    <Head title="Reportes" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageHeader
            title="Reportes"
            description="Ventas, cartera, compras e inventario. Los documentos anulados no se cuentan."
        />

        <Card>
            <CardContent class="pt-6">
                <form class="flex flex-col gap-4 sm:flex-row sm:items-end" @submit.prevent="run">
                    <div class="grid gap-2 sm:w-72">
                        <Label for="r-type">Reporte</Label>
                        <NativeSelect id="r-type" v-model="f.type">
                            <option v-for="t in types" :key="t.value" :value="t.value">{{ t.label }}</option>
                        </NativeSelect>
                    </div>
                    <template v-if="usesDates()">
                        <div class="grid gap-2">
                            <Label for="r-from">Desde</Label>
                            <Input id="r-from" v-model="f.from" type="date" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="r-to">Hasta</Label>
                            <Input id="r-to" v-model="f.to" type="date" />
                        </div>
                    </template>
                    <Button type="submit">Generar</Button>
                    <template v-if="can('reports.export')">
                        <Button as="a" variant="outline" :href="exportUrl('xlsx')"><Download /> Excel</Button>
                        <Button as="a" variant="outline" :href="exportUrl('pdf')"><Download /> PDF</Button>
                        <Button as="a" variant="outline" :href="exportUrl('csv')"><Download /> CSV</Button>
                    </template>
                </form>
            </CardContent>
        </Card>

        <Card v-if="report.chart.length">
            <CardContent class="pt-6"><BarList :items="report.chart" /></CardContent>
        </Card>

        <Card>
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead v-for="(label, key) in report.columns" :key="key" :class="isNumber(String(key)) ? 'text-right' : ''">{{
                            label
                        }}</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableEmpty v-if="report.rows.length === 0" :colspan="Object.keys(report.columns).length" />
                    <TableRow v-for="(row, i) in report.rows" :key="i">
                        <TableCell v-for="(_, key) in report.columns" :key="key" :class="isNumber(String(key)) ? 'tabular text-right' : ''">
                            {{ show(String(key), row[key]) }}
                        </TableCell>
                    </TableRow>
                </TableBody>
                <TableFooter v-if="Object.keys(report.totals).length && report.rows.length">
                    <TableRow>
                        <TableCell
                            v-for="(_, key, idx) in report.columns"
                            :key="key"
                            :class="isNumber(String(key)) ? 'tabular text-right font-semibold' : 'font-semibold'"
                        >
                            {{ key in report.totals ? formatMoney(report.totals[key]) : idx === 0 ? 'Total' : '' }}
                        </TableCell>
                    </TableRow>
                </TableFooter>
            </Table>
        </Card>
    </AppLayout>
</template>
