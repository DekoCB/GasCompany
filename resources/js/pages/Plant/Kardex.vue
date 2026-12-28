<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import PlantTabs from '@/components/PlantTabs.vue';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { Table, TableBody, TableCell, TableEmpty, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDate, formatQuantity } from '@/lib/format';
import type { BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';

const props = defineProps<{
    movements: { date: string; number: string; plate: string | null; customer: string; product: string; weight_kg: string; filled_out: string; empties_in: number; empties_sold: number; loaned: number }[];
    balances: { customer: string; product: string; balance: number }[];
    stock: { name: string; weight_kg: string; qty: string }[];
    customers: { id: number; name: string }[];
    filters: { from: string; to: string; customer: string };
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Planta GLP', href: '/planta/reporte-diario' }, { title: 'Kardex de cilindros', href: '#' }];
const f = reactive({ ...props.filters });
const apply = () => router.get(route('plant.kardex'), { from: f.from, to: f.to, customer: f.customer || undefined }, { preserveState: true });

const sum = (k: 'filled_out' | 'empties_in' | 'empties_sold' | 'loaned') => props.movements.reduce((s, m) => s + Number(m[k]), 0);
const totals = computed(() => ({ out: sum('filled_out'), inn: sum('empties_in'), sold: sum('empties_sold'), loan: sum('loaned') }));
</script>

<template>
    <Head title="Kardex de cilindros" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageHeader title="Kardex de cilindros" description="Entradas y salidas de cilindros por cliente y tipo, saldo de balones prestados y existencia de llenos." />
        <PlantTabs current="kardex" />

        <Card>
            <CardContent class="grid gap-3 pt-6 sm:grid-cols-4">
                <div class="grid gap-1"><Label for="k-from">Desde</Label><Input id="k-from" v-model="f.from" type="date" @change="apply" /></div>
                <div class="grid gap-1"><Label for="k-to">Hasta</Label><Input id="k-to" v-model="f.to" type="date" @change="apply" /></div>
                <div class="grid gap-1 sm:col-span-2">
                    <Label for="k-cus">Cliente</Label>
                    <NativeSelect id="k-cus" v-model="f.customer" @update:model-value="apply">
                        <option value="">Todos</option>
                        <option v-for="c in customers" :key="c.id" :value="String(c.id)">{{ c.name }}</option>
                    </NativeSelect>
                </div>
            </CardContent>
        </Card>

        <div class="grid gap-4 lg:grid-cols-2">
            <Card>
                <CardContent class="pt-6"><h2 class="text-sm font-medium">Existencia de cilindros llenos (almacenes)</h2></CardContent>
                <Table>
                    <TableHeader><TableRow class="hover:bg-transparent"><TableHead>Tipo</TableHead><TableHead class="text-right">Llenos</TableHead></TableRow></TableHeader>
                    <TableBody>
                        <TableEmpty v-if="stock.length === 0" :colspan="2" />
                        <TableRow v-for="s in stock" :key="s.name"><TableCell class="font-medium">{{ s.name }}</TableCell><TableCell class="tabular text-right">{{ formatQuantity(Number(s.qty)) }}</TableCell></TableRow>
                    </TableBody>
                </Table>
            </Card>
            <Card>
                <CardContent class="pt-6"><h2 class="text-sm font-medium">Balones prestados en poder de clientes (saldo)</h2></CardContent>
                <Table>
                    <TableHeader><TableRow class="hover:bg-transparent"><TableHead>Cliente</TableHead><TableHead>Tipo</TableHead><TableHead class="text-right">Saldo</TableHead></TableRow></TableHeader>
                    <TableBody>
                        <TableEmpty v-if="balances.length === 0" :colspan="3" />
                        <TableRow v-for="(b, i) in balances" :key="i"><TableCell>{{ b.customer }}</TableCell><TableCell>{{ b.product }}</TableCell><TableCell class="tabular text-right font-semibold">{{ b.balance }}</TableCell></TableRow>
                    </TableBody>
                </Table>
            </Card>
        </div>

        <Card>
            <CardContent class="pt-6"><h2 class="text-sm font-medium">Movimientos del período</h2></CardContent>
            <Table>
                <TableHeader>
                    <TableRow class="hover:bg-transparent">
                        <TableHead>Fecha</TableHead><TableHead>CI</TableHead><TableHead>Cliente</TableHead><TableHead>Placa</TableHead><TableHead>Tipo</TableHead>
                        <TableHead class="text-right">Llenos salida</TableHead><TableHead class="text-right">Vacíos entrada</TableHead>
                        <TableHead class="text-right">Bal. vend.</TableHead><TableHead class="text-right">Bal. falta</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableEmpty v-if="movements.length === 0" :colspan="9" />
                    <TableRow v-for="(m, i) in movements" :key="i">
                        <TableCell class="tabular text-muted-foreground">{{ formatDate(m.date) }}</TableCell>
                        <TableCell class="tabular">{{ m.number }}</TableCell>
                        <TableCell>{{ m.customer }}</TableCell>
                        <TableCell class="font-mono text-xs">{{ m.plate }}</TableCell>
                        <TableCell>{{ m.product }}</TableCell>
                        <TableCell class="tabular text-right">{{ formatQuantity(Number(m.filled_out)) }}</TableCell>
                        <TableCell class="tabular text-right">{{ m.empties_in }}</TableCell>
                        <TableCell class="tabular text-right">{{ m.empties_sold }}</TableCell>
                        <TableCell class="tabular text-right">{{ m.loaned }}</TableCell>
                    </TableRow>
                    <TableRow v-if="movements.length" class="bg-muted/40 font-semibold hover:bg-muted/40">
                        <TableCell :colspan="5">Totales</TableCell>
                        <TableCell class="tabular text-right">{{ formatQuantity(totals.out) }}</TableCell>
                        <TableCell class="tabular text-right">{{ totals.inn }}</TableCell>
                        <TableCell class="tabular text-right">{{ totals.sold }}</TableCell>
                        <TableCell class="tabular text-right">{{ totals.loan }}</TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </Card>
    </AppLayout>
</template>
