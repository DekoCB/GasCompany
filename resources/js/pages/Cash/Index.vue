<script setup lang="ts">
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { Table, TableBody, TableCell, TableEmpty, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { usePermissions } from '@/composables/usePermissions';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDateTime, formatMoney, formatQuantity } from '@/lib/format';
import type { BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Ban, ClipboardList, Eye, HandCoins } from 'lucide-vue-next';
import { onBeforeUnmount, onMounted, ref } from 'vue';

interface Movement {
    id: number;
    type: 'income' | 'expense';
    concept: string;
    amount: string;
    status: 'active' | 'annulled';
    time: string;
}
interface PendingOrder {
    id: number;
    number: string;
    customer: string;
    creator: string | null;
    total: string;
    kilos: string;
    created_at: string;
    summary: string;
}
interface Summary {
    opening: string;
    cash_sales: string;
    cash_collections: string;
    income: string;
    expense: string;
    expected: string;
}
const props = defineProps<{
    pending_orders: PendingOrder[] | null;
    current: { id: number; opened_at: string; summary: Summary; movements: Movement[] } | null;
    history: { id: number; opened_at: string; closed_at: string | null; opening: string; expected: string; counted: string; difference: string }[];
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Caja', href: '/caja' }];

// Los pedidos que arma almacén aparecen aquí solos: se consulta cada 10 segundos.
let timer: ReturnType<typeof setInterval>;
onMounted(() => {
    if (props.pending_orders !== null) {
        timer = setInterval(() => router.reload({ only: ['pending_orders'] }), 10000);
    }
});
onBeforeUnmount(() => clearInterval(timer));
const charging = ref<number | null>(null);
const chargeOrder = (order: PendingOrder) =>
    router.post(route('orders.charge', { order: order.id }), {}, { onStart: () => (charging.value = order.id), onFinish: () => (charging.value = null) });
const { can } = usePermissions();

const openForm = useForm({ opening_amount: '0.00' });
const moveForm = useForm({ type: 'income', concept: '', amount: '' });
const closeForm = useForm({ counted_amount: '', notes: '' });
const annulForm = useForm({ reason: '' });
const target = ref<Movement | null>(null);

const openCash = () => openForm.post(route('cash.open'), { preserveScroll: true });
const addMovement = () => moveForm.post(route('cash.movement'), { preserveScroll: true, onSuccess: () => moveForm.reset('concept', 'amount') });
const closeCash = () => closeForm.post(route('cash.close'), { preserveScroll: true, onSuccess: () => closeForm.reset() });
const annul = () => {
    if (!target.value) return;
    annulForm.post(route('cash.movement.annul', { movement: target.value.id }), {
        preserveScroll: true,
        onSuccess: () => {
            target.value = null;
            annulForm.reset();
        },
    });
};
const closeDialog = (open: boolean) => {
    if (!open) {
        target.value = null;
        annulForm.reset();
    }
};
</script>

<template>
    <Head title="Caja" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageHeader
            title="Caja"
            description="Turno de caja único. El efectivo esperado suma ventas al contado y cobranzas en efectivo del turno más los ingresos y egresos manuales."
        />

        <!-- Pedidos por cobrar -->
        <Card v-if="pending_orders !== null">
            <CardHeader class="flex-row items-center justify-between space-y-0">
                <CardTitle class="flex items-center gap-2 text-base">
                    <ClipboardList class="size-4 text-primary" /> Pedidos por cobrar
                    <Badge :variant="pending_orders.length > 0 ? 'warning' : 'secondary'">{{ pending_orders.length }}</Badge>
                </CardTitle>
                <p v-if="!current && pending_orders.length > 0" class="text-xs text-muted-foreground">Abre la caja para poder cobrarlos.</p>
            </CardHeader>
            <p v-if="pending_orders.length === 0" class="px-6 pb-6 text-sm text-muted-foreground">No hay pedidos esperando cobro. Cuando almacén envíe uno aparecerá aquí.</p>
            <ul v-else class="divide-y">
                <li v-for="o in pending_orders" :key="o.id" class="flex flex-col gap-3 px-6 py-4 sm:flex-row sm:items-center">
                    <div class="min-w-0 flex-1">
                        <p class="flex flex-wrap items-center gap-x-3 text-sm">
                            <span class="tabular font-semibold">{{ o.number }}</span>
                            <span class="font-medium">{{ o.customer }}</span>
                            <span class="text-xs text-muted-foreground">{{ formatDateTime(o.created_at) }}<template v-if="o.creator"> · {{ o.creator }}</template></span>
                        </p>
                        <p class="mt-0.5 truncate text-xs text-muted-foreground">{{ o.summary }}</p>
                    </div>
                    <div class="tabular text-right">
                        <p class="text-lg font-semibold">{{ formatMoney(o.total) }}</p>
                        <p v-if="Number(o.kilos) > 0" class="text-xs text-muted-foreground">{{ formatQuantity(o.kilos) }} kg</p>
                    </div>
                    <div class="flex items-center gap-2">
                        <Button variant="ghost" size="icon" as-child :title="`Ver ${o.number}`">
                            <Link :href="route('orders.show', { order: o.id })"><Eye /></Link>
                        </Button>
                        <Button :disabled="!current || charging === o.id" @click="chargeOrder(o)"><HandCoins /> Cobrar</Button>
                    </div>
                </li>
            </ul>
        </Card>

        <!-- Sin turno abierto -->
        <Card v-if="!current">
            <CardHeader><CardTitle class="text-base">La caja está cerrada</CardTitle></CardHeader>
            <CardContent v-if="can('cash_register.create')">
                <form class="flex flex-col gap-3 sm:flex-row sm:items-end" @submit.prevent="openCash">
                    <div class="grid gap-2">
                        <Label for="opening_amount">Efectivo inicial (S/)</Label>
                        <Input id="opening_amount" v-model="openForm.opening_amount" type="number" step="0.01" min="0" inputmode="decimal" required />
                        <InputError :message="openForm.errors.opening_amount" />
                    </div>
                    <Button type="submit" :disabled="openForm.processing">Abrir caja</Button>
                </form>
            </CardContent>
        </Card>

        <!-- Turno abierto -->
        <template v-else>
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                <Card
                    v-for="[label, value] in [
                        ['Apertura', current.summary.opening],
                        ['Ventas al contado', current.summary.cash_sales],
                        ['Cobranzas en efectivo', current.summary.cash_collections],
                        ['Otros ingresos', current.summary.income],
                        ['Egresos', current.summary.expense],
                        ['Efectivo esperado', current.summary.expected],
                    ]"
                    :key="label"
                >
                    <CardContent class="pt-6">
                        <p class="text-sm text-muted-foreground">{{ label }}</p>
                        <p class="tabular text-2xl font-semibold">{{ formatMoney(value) }}</p>
                    </CardContent>
                </Card>
            </div>
            <p class="text-sm text-muted-foreground">Abierta desde {{ formatDateTime(current.opened_at) }}.</p>

            <div v-if="can('cash_register.create')" class="grid gap-4 lg:grid-cols-2">
                <Card>
                    <CardHeader><CardTitle class="text-base">Registrar ingreso o egreso</CardTitle></CardHeader>
                    <CardContent>
                        <form class="grid gap-4" @submit.prevent="addMovement">
                            <div class="grid gap-4 sm:grid-cols-2">
                                <div class="grid gap-2">
                                    <Label for="m-type">Tipo</Label>
                                    <NativeSelect id="m-type" v-model="moveForm.type">
                                        <option value="income">Ingreso</option>
                                        <option value="expense">Egreso</option>
                                    </NativeSelect>
                                    <InputError :message="moveForm.errors.type" />
                                </div>
                                <div class="grid gap-2">
                                    <Label for="m-amount">Monto (S/)</Label>
                                    <Input
                                        id="m-amount"
                                        v-model="moveForm.amount"
                                        type="number"
                                        step="0.01"
                                        min="0.01"
                                        inputmode="decimal"
                                        required
                                    />
                                    <InputError :message="moveForm.errors.amount" />
                                </div>
                            </div>
                            <div class="grid gap-2">
                                <Label for="m-concept">Concepto</Label>
                                <Input id="m-concept" v-model="moveForm.concept" autocomplete="off" required />
                                <InputError :message="moveForm.errors.concept" />
                            </div>
                            <Button type="submit" class="justify-self-start" :disabled="moveForm.processing">Registrar</Button>
                        </form>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader><CardTitle class="text-base">Cerrar caja</CardTitle></CardHeader>
                    <CardContent>
                        <form class="grid gap-4" @submit.prevent="closeCash">
                            <div class="grid gap-2">
                                <Label for="counted">Efectivo contado (S/)</Label>
                                <Input
                                    id="counted"
                                    v-model="closeForm.counted_amount"
                                    type="number"
                                    step="0.01"
                                    min="0"
                                    inputmode="decimal"
                                    required
                                />
                                <InputError :message="closeForm.errors.counted_amount" />
                            </div>
                            <div class="grid gap-2">
                                <Label for="close-notes">Observaciones</Label>
                                <Input id="close-notes" v-model="closeForm.notes" autocomplete="off" />
                                <InputError :message="closeForm.errors.notes" />
                            </div>
                            <Button type="submit" variant="destructive" class="justify-self-start" :disabled="closeForm.processing"
                                >Cerrar caja</Button
                            >
                        </form>
                    </CardContent>
                </Card>
            </div>

            <Card>
                <CardHeader><CardTitle class="text-base">Movimientos manuales del turno</CardTitle></CardHeader>
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Hora</TableHead>
                            <TableHead>Tipo</TableHead>
                            <TableHead>Concepto</TableHead>
                            <TableHead class="text-right">Monto</TableHead>
                            <TableHead>Estado</TableHead>
                            <TableHead class="text-right">Acciones</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableEmpty v-if="current.movements.length === 0" :colspan="6" />
                        <TableRow v-for="m in current.movements" :key="m.id">
                            <TableCell class="tabular text-muted-foreground">{{ formatDateTime(m.time) }}</TableCell>
                            <TableCell>{{ m.type === 'income' ? 'Ingreso' : 'Egreso' }}</TableCell>
                            <TableCell>{{ m.concept }}</TableCell>
                            <TableCell class="tabular text-right font-medium">{{ formatMoney(m.amount) }}</TableCell>
                            <TableCell>
                                <Badge :variant="m.status === 'annulled' ? 'destructive' : 'success'">{{
                                    m.status === 'annulled' ? 'Anulado' : 'Vigente'
                                }}</Badge>
                            </TableCell>
                            <TableCell>
                                <div class="flex justify-end">
                                    <Button
                                        v-if="m.status === 'active' && can('cash_register.annul')"
                                        variant="ghost"
                                        size="icon"
                                        title="Anular movimiento"
                                        :aria-label="`Anular movimiento ${m.concept}`"
                                        @click="target = m"
                                    >
                                        <Ban class="text-destructive" />
                                    </Button>
                                </div>
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </Card>
        </template>

        <Card>
            <CardHeader><CardTitle class="text-base">Turnos cerrados (últimos 20)</CardTitle></CardHeader>
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>Apertura</TableHead>
                        <TableHead>Cierre</TableHead>
                        <TableHead class="text-right">Esperado</TableHead>
                        <TableHead class="text-right">Contado</TableHead>
                        <TableHead class="text-right">Diferencia</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableEmpty v-if="history.length === 0" :colspan="5" />
                    <TableRow v-for="h in history" :key="h.id">
                        <TableCell class="tabular">{{ formatDateTime(h.opened_at) }}</TableCell>
                        <TableCell class="tabular">{{ formatDateTime(h.closed_at) }}</TableCell>
                        <TableCell class="tabular text-right">{{ formatMoney(h.expected) }}</TableCell>
                        <TableCell class="tabular text-right">{{ formatMoney(h.counted) }}</TableCell>
                        <TableCell class="tabular text-right font-medium" :class="Number(h.difference) !== 0 ? 'text-destructive' : ''">
                            {{ formatMoney(h.difference) }}
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </Card>

        <ConfirmDialog
            :open="target !== null"
            title="Anular movimiento"
            description="El movimiento deja de contarse en el efectivo esperado."
            confirm-label="Anular movimiento"
            destructive
            :processing="annulForm.processing"
            @update:open="closeDialog"
            @confirm="annul"
        >
            <div class="grid gap-2">
                <Label for="annul-reason">Motivo de la anulación</Label>
                <Input id="annul-reason" v-model="annulForm.reason" autocomplete="off" />
                <InputError :message="annulForm.errors.reason" />
            </div>
        </ConfirmDialog>
    </AppLayout>
</template>
