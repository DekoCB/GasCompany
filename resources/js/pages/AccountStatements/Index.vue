<script setup lang="ts">
import InstallmentStateBadge from '@/components/InstallmentStateBadge.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { Table, TableBody, TableCell, TableEmpty, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDate, formatMoney } from '@/lib/format';
import type { BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/vue3';
import { Download, Printer } from 'lucide-vue-next';
import { usePermissions } from '@/composables/usePermissions';

defineProps<{
    customers: { id: number; label: string }[];
    selected: number | null;
    statement: {
        customer: { id: number; name: string; document: string; credit_limit: string };
        generated_on: string;
        entries: { date: string; type: 'sale' | 'collection'; document: string; detail: string; charge: string; payment: string; balance: string }[];
        installments: {
            id: number;
            sale: string;
            number: number;
            due_date: string;
            amount: string;
            paid_amount: string;
            pending: string;
            state: 'paid' | 'overdue' | 'pending';
        }[];
        summary: { charged: string; paid: string; balance: string; overdue: string };
    } | null;
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Estados de cuenta', href: '/estados-de-cuenta' }];

const { can } = usePermissions();
const print = () => window.print();
const choose = (id: string) => router.get(route('statements.index'), id ? { customer: id } : {}, { preserveScroll: true });
</script>

<template>
    <Head title="Estados de cuenta" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageHeader title="Estados de cuenta" description="Cargos y abonos de ventas a crédito, con saldo acumulado. No incluye documentos anulados.">
            <template #actions>
                <Button v-if="statement" variant="outline" @click="print"><Printer /> Imprimir</Button>
                <template v-if="statement && can('account_statements.export')">
                    <Button as="a" variant="outline" :href="route('statements.export', { customer: statement.customer.id, format: 'pdf' })"
                        ><Download /> PDF</Button
                    >
                    <Button as="a" variant="outline" :href="route('statements.export', { customer: statement.customer.id, format: 'xlsx' })"
                        ><Download /> Excel</Button
                    >
                </template>
            </template>
        </PageHeader>

        <Card class="print:hidden">
            <CardContent class="grid gap-2 pt-6 sm:max-w-xl">
                <Label for="customer">Cliente</Label>
                <NativeSelect id="customer" :model-value="selected ? String(selected) : ''" @update:model-value="choose">
                    <option value="">Selecciona un cliente con ventas a crédito</option>
                    <option v-for="c in customers" :key="c.id" :value="String(c.id)">{{ c.label }}</option>
                </NativeSelect>
                <p v-if="customers.length === 0" class="text-sm text-muted-foreground">Aún no hay clientes con ventas a crédito.</p>
            </CardContent>
        </Card>

        <template v-if="statement">
            <Card>
                <CardContent class="grid gap-4 pt-6 sm:grid-cols-2 lg:grid-cols-4">
                    <div class="sm:col-span-2">
                        <p class="text-sm text-muted-foreground">Cliente</p>
                        <p class="text-lg font-semibold">{{ statement.customer.name }}</p>
                        <p class="tabular text-sm text-muted-foreground">
                            {{ statement.customer.document }} · al {{ formatDate(statement.generated_on) }}
                        </p>
                    </div>
                    <div>
                        <p class="text-sm text-muted-foreground">Límite de crédito</p>
                        <p class="tabular text-lg font-semibold">{{ formatMoney(statement.customer.credit_limit) }}</p>
                    </div>
                    <div>
                        <p class="text-sm text-muted-foreground">Saldo actual</p>
                        <p class="tabular text-lg font-semibold">{{ formatMoney(statement.summary.balance) }}</p>
                        <Badge v-if="Number(statement.summary.overdue) > 0" variant="destructive"
                            >Vencido {{ formatMoney(statement.summary.overdue) }}</Badge
                        >
                    </div>
                </CardContent>
            </Card>

            <Card>
                <Table>
                    <TableHeader>
                        <TableRow class="hover:bg-transparent">
                            <TableHead>Fecha</TableHead>
                            <TableHead>Documento</TableHead>
                            <TableHead>Detalle</TableHead>
                            <TableHead class="text-right">Cargo</TableHead>
                            <TableHead class="text-right">Abono</TableHead>
                            <TableHead class="text-right">Saldo</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableEmpty v-if="statement.entries.length === 0" :colspan="6" />
                        <TableRow v-for="(e, i) in statement.entries" :key="i">
                            <TableCell class="tabular text-muted-foreground">{{ formatDate(e.date) }}</TableCell>
                            <TableCell class="tabular font-medium">{{ e.document }}</TableCell>
                            <TableCell>{{ e.detail }}</TableCell>
                            <TableCell class="tabular text-right">{{ Number(e.charge) > 0 ? formatMoney(e.charge) : '' }}</TableCell>
                            <TableCell class="tabular text-right text-success">{{ Number(e.payment) > 0 ? formatMoney(e.payment) : '' }}</TableCell>
                            <TableCell class="tabular text-right font-medium">{{ formatMoney(e.balance) }}</TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </Card>

            <Card>
                <CardContent class="pt-6"><h2 class="text-sm font-medium">Cuotas</h2></CardContent>
                <Table>
                    <TableHeader>
                        <TableRow class="hover:bg-transparent">
                            <TableHead>Venta</TableHead>
                            <TableHead>Cuota</TableHead>
                            <TableHead>Vencimiento</TableHead>
                            <TableHead class="text-right">Importe</TableHead>
                            <TableHead class="text-right">Pendiente</TableHead>
                            <TableHead>Estado</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableEmpty v-if="statement.installments.length === 0" :colspan="6" />
                        <TableRow v-for="i in statement.installments" :key="i.id">
                            <TableCell class="tabular font-medium">{{ i.sale }}</TableCell>
                            <TableCell class="tabular">{{ i.number }}</TableCell>
                            <TableCell class="tabular">{{ formatDate(i.due_date) }}</TableCell>
                            <TableCell class="tabular text-right">{{ formatMoney(i.amount) }}</TableCell>
                            <TableCell class="tabular text-right">{{ formatMoney(i.pending) }}</TableCell>
                            <TableCell><InstallmentStateBadge :state="i.state" /></TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </Card>
        </template>
    </AppLayout>
</template>
