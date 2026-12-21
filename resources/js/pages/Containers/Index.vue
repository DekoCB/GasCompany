<script setup lang="ts">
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
import { formatDate } from '@/lib/format';
import type { BreadcrumbItem } from '@/types';
import { Head, useForm } from '@inertiajs/vue3';

const props = defineProps<{
    balances: { customer_id: number; customer: string; product_id: number; product: string; balance: number; last_date: string }[];
    history: { id: number; date: string; type: 'loan' | 'return'; quantity: number; notes: string | null; customer: string; product: string }[];
    total: number;
    customers: { id: number; name: string }[];
    products: { id: number; name: string }[];
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Balones prestados', href: '/envases' }];
const { can } = usePermissions();

const now = new Date();
const today = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;

const form = useForm({ customer_id: '', product_id: '', type: 'loan', quantity: '1', movement_date: today, notes: '' });
const submit = () =>
    form.post(route('containers.store'), { preserveScroll: true, onSuccess: () => form.reset('customer_id', 'product_id', 'quantity', 'notes') });

const customersWithBalance = () => new Set(props.balances.map((b) => b.customer_id)).size;
</script>

<template>
    <Head title="Balones prestados" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageHeader title="Balones prestados" description="Envases de la empresa en poder de los clientes: préstamos y devoluciones.">
            <template #actions><ExportMenu list="envases" permission="containers.export" /></template>
        </PageHeader>

        <div class="grid gap-4 sm:grid-cols-2">
            <StatCard label="Balones en poder de clientes" :value="total" />
            <StatCard label="Clientes con balones" :value="customersWithBalance()" />
        </div>

        <Card v-if="can('containers.create')">
            <CardContent class="pt-6">
                <form class="grid gap-4 sm:grid-cols-2 lg:grid-cols-6" @submit.prevent="submit">
                    <div class="grid gap-2 lg:col-span-2">
                        <Label for="c-customer">Cliente</Label>
                        <NativeSelect id="c-customer" v-model="form.customer_id">
                            <option value="">Selecciona</option>
                            <option v-for="c in customers" :key="c.id" :value="String(c.id)">{{ c.name }}</option>
                        </NativeSelect>
                        <InputError :message="form.errors.customer_id" />
                    </div>
                    <div class="grid gap-2 lg:col-span-2">
                        <Label for="c-product">Envase</Label>
                        <NativeSelect id="c-product" v-model="form.product_id">
                            <option value="">Selecciona</option>
                            <option v-for="p in products" :key="p.id" :value="String(p.id)">{{ p.name }}</option>
                        </NativeSelect>
                        <InputError :message="form.errors.product_id" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="c-type">Movimiento</Label>
                        <NativeSelect id="c-type" v-model="form.type">
                            <option value="loan">Préstamo</option>
                            <option value="return">Devolución</option>
                        </NativeSelect>
                    </div>
                    <div class="grid gap-2">
                        <Label for="c-qty">Cantidad</Label>
                        <Input id="c-qty" v-model="form.quantity" type="number" min="1" step="1" />
                        <InputError :message="form.errors.quantity" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="c-date">Fecha</Label>
                        <Input id="c-date" v-model="form.movement_date" type="date" />
                        <InputError :message="form.errors.movement_date" />
                    </div>
                    <div class="grid gap-2 lg:col-span-4">
                        <Label for="c-notes">Observaciones (opcional)</Label>
                        <Input id="c-notes" v-model="form.notes" autocomplete="off" />
                    </div>
                    <div class="flex items-end"><Button type="submit" :disabled="form.processing">Registrar</Button></div>
                </form>
            </CardContent>
        </Card>

        <Card>
            <CardContent class="pt-6"><h2 class="text-sm font-medium">Saldo por cliente</h2></CardContent>
            <Table>
                <TableHeader>
                    <TableRow class="hover:bg-transparent">
                        <TableHead>Cliente</TableHead>
                        <TableHead>Envase</TableHead>
                        <TableHead>Último movimiento</TableHead>
                        <TableHead class="text-right">En su poder</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableEmpty v-if="balances.length === 0" :colspan="4" />
                    <TableRow v-for="b in balances" :key="`${b.customer_id}-${b.product_id}`">
                        <TableCell class="font-medium">{{ b.customer }}</TableCell>
                        <TableCell>{{ b.product }}</TableCell>
                        <TableCell class="tabular text-muted-foreground">{{ formatDate(b.last_date) }}</TableCell>
                        <TableCell class="tabular text-right font-semibold">{{ b.balance }}</TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </Card>

        <Card>
            <CardContent class="pt-6"><h2 class="text-sm font-medium">Últimos movimientos</h2></CardContent>
            <Table>
                <TableHeader>
                    <TableRow class="hover:bg-transparent">
                        <TableHead>Fecha</TableHead>
                        <TableHead>Cliente</TableHead>
                        <TableHead>Envase</TableHead>
                        <TableHead>Movimiento</TableHead>
                        <TableHead class="text-right">Cantidad</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableEmpty v-if="history.length === 0" :colspan="5" />
                    <TableRow v-for="h in history" :key="h.id">
                        <TableCell class="tabular">{{ formatDate(h.date) }}</TableCell>
                        <TableCell>{{ h.customer }}</TableCell>
                        <TableCell
                            >{{ h.product }} <span v-if="h.notes" class="block text-xs text-muted-foreground">{{ h.notes }}</span></TableCell
                        >
                        <TableCell
                            ><Badge :variant="h.type === 'loan' ? 'warning' : 'success'">{{
                                h.type === 'loan' ? 'Préstamo' : 'Devolución'
                            }}</Badge></TableCell
                        >
                        <TableCell class="tabular text-right">{{ h.quantity }}</TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </Card>
    </AppLayout>
</template>
