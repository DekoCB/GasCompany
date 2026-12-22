<script setup lang="ts">
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Table, TableBody, TableCell, TableFooter, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { usePermissions } from '@/composables/usePermissions';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDateTime, formatMoney, formatQuantity } from '@/lib/format';
import type { BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Ban, Landmark } from 'lucide-vue-next';
import { ref } from 'vue';

const props = defineProps<{
    order: {
        id: number;
        number: string;
        status: 'pending' | 'charged' | 'cancelled';
        customer: string;
        customer_document: string;
        warehouse: string;
        created_by: string | null;
        created_at: string;
        notes: string | null;
        total: string;
        kilos: string;
        sale: { id: number; number: string } | null;
        cancel_reason: string | null;
        items: { id: number; sku: string; name: string; unit: string; quantity: string; unit_price: string; line_total: string }[];
    };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Pedidos', href: '/pedidos' },
    { title: props.order.number, href: '#' },
];
const { can } = usePermissions();

const statusLabel = { pending: 'Pendiente de cobro', charged: 'Cobrado', cancelled: 'Anulado' } as const;
const statusVariant = { pending: 'warning', charged: 'success', cancelled: 'destructive' } as const;

const confirmCancel = ref(false);
const form = useForm({ reason: '' });
const cancel = () =>
    form.post(route('orders.cancel', { order: props.order.id }), {
        preserveScroll: true,
        onSuccess: () => {
            confirmCancel.value = false;
            form.reset();
        },
    });
const closeDialog = (open: boolean) => {
    if (!open) {
        confirmCancel.value = false;
        form.reset();
        form.clearErrors();
    }
};
const charging = ref(false);
const charge = () => router.post(route('orders.charge', { order: props.order.id }), {}, { onStart: () => (charging.value = true), onFinish: () => (charging.value = false) });
</script>

<template>
    <Head :title="`Pedido ${order.number}`" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageHeader :title="`Pedido ${order.number}`" :description="`${order.customer} · ${formatDateTime(order.created_at)}`">
            <template #actions>
                <Badge :variant="statusVariant[order.status]">{{ statusLabel[order.status] }}</Badge>
                <Button v-if="order.sale" variant="outline" as-child>
                    <Link :href="route('sales.show', { sale: order.sale.id })">Ver venta {{ order.sale.number }}</Link>
                </Button>
                <Button v-if="order.status === 'pending' && can('orders.charge')" :disabled="charging" @click="charge"><Landmark /> Cobrar ahora</Button>
                <Button v-if="order.status === 'pending' && can('orders.annul')" variant="destructive" @click="confirmCancel = true"><Ban /> Anular</Button>
            </template>
        </PageHeader>

        <Card>
            <CardContent class="grid gap-4 pt-6 text-sm sm:grid-cols-2 lg:grid-cols-4">
                <div>
                    <p class="text-muted-foreground">Cliente</p>
                    <p class="font-medium">{{ order.customer }}</p>
                    <p class="tabular text-xs text-muted-foreground">{{ order.customer_document }}</p>
                </div>
                <div>
                    <p class="text-muted-foreground">Almacén de salida</p>
                    <p class="font-medium">{{ order.warehouse }}</p>
                </div>
                <div>
                    <p class="text-muted-foreground">Armado por</p>
                    <p class="font-medium">{{ order.created_by ?? '—' }}</p>
                </div>
                <div>
                    <p class="text-muted-foreground">Kilos</p>
                    <p class="tabular font-medium">{{ formatQuantity(order.kilos) }} kg</p>
                </div>
                <div v-if="order.cancel_reason" class="sm:col-span-2">
                    <p class="text-muted-foreground">Motivo de anulación</p>
                    <p class="font-medium">{{ order.cancel_reason }}</p>
                </div>
                <div v-if="order.notes" class="sm:col-span-2 lg:col-span-4">
                    <p class="text-muted-foreground">Observaciones</p>
                    <p>{{ order.notes }}</p>
                </div>
            </CardContent>
        </Card>

        <Card>
            <Table>
                <TableHeader>
                    <TableRow class="hover:bg-transparent">
                        <TableHead>Código</TableHead>
                        <TableHead>Producto</TableHead>
                        <TableHead class="text-right">Cantidad</TableHead>
                        <TableHead class="text-right">Precio unitario</TableHead>
                        <TableHead class="text-right">Importe</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="item in order.items" :key="item.id">
                        <TableCell class="tabular font-medium">{{ item.sku }}</TableCell>
                        <TableCell>{{ item.name }}</TableCell>
                        <TableCell class="tabular text-right">{{ formatQuantity(item.quantity) }} {{ item.unit }}</TableCell>
                        <TableCell class="tabular text-right">{{ formatMoney(item.unit_price) }}</TableCell>
                        <TableCell class="tabular text-right">{{ formatMoney(item.line_total) }}</TableCell>
                    </TableRow>
                </TableBody>
                <TableFooter>
                    <TableRow>
                        <TableCell colspan="4" class="text-right font-semibold">Total a cobrar</TableCell>
                        <TableCell class="tabular text-right font-semibold">{{ formatMoney(order.total) }}</TableCell>
                    </TableRow>
                </TableFooter>
            </Table>
        </Card>

        <ConfirmDialog :open="confirmCancel" title="Anular pedido" description="El pedido saldrá de la lista de Caja. No se ha descontado stock." confirm-label="Anular pedido" destructive :processing="form.processing" @update:open="closeDialog" @confirm="cancel">
            <div class="grid gap-2">
                <Label for="cancel-reason">Motivo</Label>
                <Input id="cancel-reason" v-model="form.reason" autocomplete="off" />
                <InputError :message="form.errors.reason" />
            </div>
        </ConfirmDialog>
    </AppLayout>
</template>
