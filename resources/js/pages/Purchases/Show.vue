<script setup lang="ts">
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/PageHeader.vue';
import PurchaseStatusBadge from '@/components/PurchaseStatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Table, TableBody, TableCell, TableFooter, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { usePermissions } from '@/composables/usePermissions';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDate, formatDateTime, formatMoney, formatQuantity } from '@/lib/format';
import type { BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Ban, PackageCheck, Pencil, Printer } from 'lucide-vue-next';
import { ref } from 'vue';

interface Item {
    id: number;
    sku: string;
    name: string;
    unit: string;
    quantity: string;
    unit_cost: string;
    line_total: string;
}

const props = defineProps<{
    purchase: {
        id: number;
        number: string;
        status: string;
        date: string;
        supplier: string;
        supplier_document_id: string;
        supplier_document: string | null;
        payment_type: 'cash' | 'credit';
        due_date: string | null;
        paid_amount: string;
        warehouse: string;
        notes: string | null;
        total: string;
        created_by: string | null;
        received_at: string | null;
        annulled_at: string | null;
        annul_reason: string | null;
        items: Item[];
    };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Compras', href: '/compras' },
    { title: props.purchase.number, href: '#' },
];

const { can } = usePermissions();

const confirmReceive = ref(false);
const receiving = ref(false);
const receive = () => {
    receiving.value = true;
    router.post(
        route('purchases.receive', { purchase: props.purchase.id }),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                receiving.value = false;
                confirmReceive.value = false;
            },
        },
    );
};

const confirmAnnul = ref(false);
const annulForm = useForm({ reason: '' });
const annul = () =>
    annulForm.post(route('purchases.annul', { purchase: props.purchase.id }), {
        preserveScroll: true,
        onSuccess: () => {
            confirmAnnul.value = false;
            annulForm.reset();
        },
    });
const closeAnnul = (open: boolean) => {
    if (!open) {
        confirmAnnul.value = false;
        annulForm.reset();
        annulForm.clearErrors();
    }
};
</script>

<template>
    <Head :title="`Compra ${purchase.number}`" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageHeader :title="`Compra ${purchase.number}`" :description="`${purchase.supplier} · ${formatDate(purchase.date)}`">
            <template #actions>
                <PurchaseStatusBadge :status="purchase.status" />
                <Button variant="outline" as-child>
                    <a :href="route('purchases.pdf', { purchase: purchase.id })" target="_blank"><Printer /> Imprimir / PDF</a>
                </Button>
                <Button v-if="purchase.status === 'draft' && can('purchases.edit')" variant="outline" as-child>
                    <Link :href="route('purchases.edit', { purchase: purchase.id })"><Pencil /> Editar</Link>
                </Button>
                <Button v-if="purchase.status === 'draft' && can('purchases.approve')" @click="confirmReceive = true"
                    ><PackageCheck /> Confirmar recepción</Button
                >
                <Button v-if="purchase.status !== 'annulled' && can('purchases.annul')" variant="destructive" @click="confirmAnnul = true"
                    ><Ban /> Anular</Button
                >
            </template>
        </PageHeader>

        <Card>
            <CardContent class="grid gap-4 pt-6 text-sm sm:grid-cols-2 lg:grid-cols-4">
                <div>
                    <p class="text-muted-foreground">Proveedor</p>
                    <p class="font-medium">{{ purchase.supplier }}</p>
                    <p class="tabular text-xs text-muted-foreground uppercase">{{ purchase.supplier_document_id }}</p>
                </div>
                <div>
                    <p class="text-muted-foreground">Almacén de destino</p>
                    <p class="font-medium">{{ purchase.warehouse }}</p>
                </div>
                <div>
                    <p class="text-muted-foreground">Comprobante del proveedor</p>
                    <p class="font-medium">{{ purchase.supplier_document ?? '—' }}</p>
                </div>
                <div>
                    <p class="text-muted-foreground">Registrada por</p>
                    <p class="font-medium">{{ purchase.created_by ?? '—' }}</p>
                </div>
                <div>
                    <p class="text-muted-foreground">Forma de pago</p>
                    <p class="font-medium">{{ purchase.payment_type === 'credit' ? `Crédito · vence ${formatDate(purchase.due_date)}` : 'Contado' }}</p>
                    <p v-if="purchase.payment_type === 'credit'" class="tabular text-xs text-muted-foreground">
                        Pagado {{ formatMoney(purchase.paid_amount) }} de {{ formatMoney(purchase.total) }}
                    </p>
                </div>
                <div v-if="purchase.received_at">
                    <p class="text-muted-foreground">Recibida</p>
                    <p class="font-medium">{{ formatDateTime(purchase.received_at) }}</p>
                </div>
                <div v-if="purchase.annulled_at" class="sm:col-span-2">
                    <p class="text-muted-foreground">Anulada el {{ formatDateTime(purchase.annulled_at) }}</p>
                    <p class="font-medium">{{ purchase.annul_reason }}</p>
                </div>
                <div v-if="purchase.notes" class="sm:col-span-2 lg:col-span-4">
                    <p class="text-muted-foreground">Observaciones</p>
                    <p>{{ purchase.notes }}</p>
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
                        <TableHead class="text-right">Costo unitario</TableHead>
                        <TableHead class="text-right">Importe</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="item in purchase.items" :key="item.id">
                        <TableCell class="tabular font-medium">{{ item.sku }}</TableCell>
                        <TableCell>{{ item.name }}</TableCell>
                        <TableCell class="tabular text-right">{{ formatQuantity(item.quantity) }} {{ item.unit }}</TableCell>
                        <TableCell class="tabular text-right">{{ formatMoney(item.unit_cost) }}</TableCell>
                        <TableCell class="tabular text-right">{{ formatMoney(item.line_total) }}</TableCell>
                    </TableRow>
                </TableBody>
                <TableFooter>
                    <TableRow>
                        <TableCell colspan="4" class="text-right font-semibold">Total</TableCell>
                        <TableCell class="tabular text-right font-semibold">{{ formatMoney(purchase.total) }}</TableCell>
                    </TableRow>
                </TableFooter>
            </Table>
        </Card>

        <ConfirmDialog
            :open="confirmReceive"
            title="Confirmar recepción"
            description="Las cantidades de esta compra se ingresarán al stock del almacén. Esta acción solo se corrige anulando la compra."
            confirm-label="Confirmar recepción"
            :processing="receiving"
            @update:open="(v: boolean) => (confirmReceive = v)"
            @confirm="receive"
        />

        <ConfirmDialog
            :open="confirmAnnul"
            title="Anular compra"
            :description="
                purchase.status === 'received'
                    ? 'Se retirará del stock lo que ingresó esta compra. Si ya no hay existencias suficientes, la anulación se rechaza.'
                    : 'El borrador quedará anulado; no afecta el stock.'
            "
            confirm-label="Anular compra"
            destructive
            :processing="annulForm.processing"
            @update:open="closeAnnul"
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
