<script setup lang="ts">
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import ExportMenu from '@/components/ExportMenu.vue';
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatCard from '@/components/StatCard.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { Table, TableBody, TableCell, TableEmpty, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { usePermissions } from '@/composables/usePermissions';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDate, formatMoney } from '@/lib/format';
import type { BreadcrumbItem, SelectOption } from '@/types';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Ban, HandCoins } from 'lucide-vue-next';
import { ref } from 'vue';

interface Row {
    id: number;
    number: string;
    supplier: string;
    date: string;
    due_date: string | null;
    total: string;
    balance: string;
    overdue: boolean;
}
interface Payment {
    id: number;
    date: string;
    number: string;
    supplier: string;
    amount: string;
    method: string;
    reference: string | null;
    status: 'active' | 'annulled';
}

defineProps<{ rows: Row[]; payments: Payment[]; summary: { pending: string; overdue: string }; methods: SelectOption[] }>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Cuentas por pagar', href: '/cuentas-por-pagar' }];
const { can } = usePermissions();

const now = new Date();
const today = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;

const paying = ref<Row | null>(null);
const form = useForm({ amount: '', method: 'transfer', payment_date: today, reference: '' });
const openPay = (row: Row) => {
    form.reset();
    form.clearErrors();
    form.amount = row.balance;
    paying.value = row;
};
const pay = () => {
    if (!paying.value) return;
    form.post(route('payables.pay', { purchase: paying.value.id }), { preserveScroll: true, onSuccess: () => (paying.value = null) });
};

const annulling = ref<Payment | null>(null);
const annulForm = useForm({ reason: '' });
const annul = () => {
    if (!annulling.value) return;
    annulForm.post(route('payables.annul', { payment: annulling.value.id }), {
        preserveScroll: true,
        onSuccess: () => {
            annulling.value = null;
            annulForm.reset();
        },
    });
};
</script>

<template>
    <Head title="Cuentas por pagar" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageHeader title="Cuentas por pagar" description="Compras a crédito recibidas y pendientes de pago a proveedores.">
            <template #actions><ExportMenu list="cuentas-por-pagar" permission="payables.export" /></template>
        </PageHeader>

        <div class="grid gap-4 sm:grid-cols-2">
            <StatCard label="Saldo por pagar" :value="formatMoney(summary.pending)" />
            <StatCard label="De lo cual vencido" :value="formatMoney(summary.overdue)" :alert="Number(summary.overdue) > 0" />
        </div>

        <Card>
            <Table>
                <TableHeader>
                    <TableRow class="hover:bg-transparent">
                        <TableHead>Compra</TableHead>
                        <TableHead>Proveedor</TableHead>
                        <TableHead>Vence</TableHead>
                        <TableHead class="text-right">Total</TableHead>
                        <TableHead class="text-right">Saldo</TableHead>
                        <TableHead class="text-right">Acciones</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableEmpty v-if="rows.length === 0" :colspan="6" />
                    <TableRow v-for="r in rows" :key="r.id">
                        <TableCell class="tabular font-medium">
                            <Link :href="route('purchases.show', { purchase: r.id })" class="hover:underline">{{ r.number }}</Link>
                            <span class="block text-xs font-normal text-muted-foreground">{{ formatDate(r.date) }}</span>
                        </TableCell>
                        <TableCell>{{ r.supplier }}</TableCell>
                        <TableCell class="tabular">
                            {{ formatDate(r.due_date) }}
                            <Badge v-if="r.overdue" variant="destructive" class="ml-2">Vencida</Badge>
                        </TableCell>
                        <TableCell class="tabular text-right">{{ formatMoney(r.total) }}</TableCell>
                        <TableCell class="tabular text-right font-semibold">{{ formatMoney(r.balance) }}</TableCell>
                        <TableCell class="text-right">
                            <Button v-if="can('payables.create')" variant="outline" size="sm" @click="openPay(r)"><HandCoins /> Pagar</Button>
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </Card>

        <Card>
            <CardContent class="pt-6"><h2 class="text-sm font-medium">Últimos pagos</h2></CardContent>
            <Table>
                <TableHeader>
                    <TableRow class="hover:bg-transparent">
                        <TableHead>Fecha</TableHead>
                        <TableHead>Proveedor</TableHead>
                        <TableHead>Compra</TableHead>
                        <TableHead>Medio</TableHead>
                        <TableHead class="text-right">Monto</TableHead>
                        <TableHead>Estado</TableHead>
                        <TableHead class="text-right">Acciones</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableEmpty v-if="payments.length === 0" :colspan="7" />
                    <TableRow v-for="p in payments" :key="p.id">
                        <TableCell class="tabular">{{ formatDate(p.date) }}</TableCell>
                        <TableCell>{{ p.supplier }}</TableCell>
                        <TableCell class="tabular">{{ p.number }}</TableCell>
                        <TableCell class="text-muted-foreground"
                            >{{ p.method }} <span v-if="p.reference" class="block text-xs">{{ p.reference }}</span></TableCell
                        >
                        <TableCell class="tabular text-right">{{ formatMoney(p.amount) }}</TableCell>
                        <TableCell
                            ><Badge :variant="p.status === 'annulled' ? 'destructive' : 'success'">{{
                                p.status === 'annulled' ? 'Anulado' : 'Vigente'
                            }}</Badge></TableCell
                        >
                        <TableCell class="text-right">
                            <Button
                                v-if="p.status === 'active' && can('payables.annul')"
                                variant="ghost"
                                size="icon"
                                title="Anular pago"
                                aria-label="Anular pago"
                                @click="annulling = p"
                                ><Ban class="text-destructive"
                            /></Button>
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </Card>

        <ConfirmDialog
            :open="paying !== null"
            title="Registrar pago"
            :description="paying ? `${paying.supplier} · ${paying.number} · saldo ${formatMoney(paying.balance)}` : ''"
            confirm-label="Registrar pago"
            :processing="form.processing"
            @update:open="(v: boolean) => !v && (paying = null)"
            @confirm="pay"
        >
            <div class="grid gap-3 sm:grid-cols-2">
                <div class="grid gap-2">
                    <Label for="pay-amount">Monto (S/)</Label>
                    <Input id="pay-amount" v-model="form.amount" type="number" step="0.01" min="0" />
                </div>
                <div class="grid gap-2">
                    <Label for="pay-date">Fecha</Label>
                    <Input id="pay-date" v-model="form.payment_date" type="date" />
                </div>
                <div class="grid gap-2">
                    <Label for="pay-method">Medio de pago</Label>
                    <NativeSelect id="pay-method" v-model="form.method">
                        <option v-for="m in methods" :key="m.value" :value="m.value">{{ m.label }}</option>
                    </NativeSelect>
                </div>
                <div class="grid gap-2">
                    <Label for="pay-ref">Referencia (opcional)</Label>
                    <Input id="pay-ref" v-model="form.reference" autocomplete="off" />
                </div>
                <InputError class="sm:col-span-2" :message="form.errors.amount || form.errors.payment_date" />
            </div>
        </ConfirmDialog>

        <ConfirmDialog
            :open="annulling !== null"
            title="Anular pago"
            description="El monto volverá a quedar pendiente en la compra."
            confirm-label="Anular pago"
            destructive
            :processing="annulForm.processing"
            @update:open="(v: boolean) => !v && (annulling = null)"
            @confirm="annul"
        >
            <div class="grid gap-2">
                <Label for="annul-reason">Motivo</Label>
                <Input id="annul-reason" v-model="annulForm.reason" autocomplete="off" />
                <InputError :message="annulForm.errors.reason" />
            </div>
        </ConfirmDialog>
    </AppLayout>
</template>
