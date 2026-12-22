<script setup lang="ts">
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import InputError from '@/components/InputError.vue';
import InstallmentStateBadge from '@/components/InstallmentStateBadge.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Table, TableBody, TableCell, TableFooter, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { usePermissions } from '@/composables/usePermissions';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDate, formatDateTime, formatMoney, formatQuantity } from '@/lib/format';
import type { BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Ban, HandCoins, Pencil, Printer } from 'lucide-vue-next';
import { ref } from 'vue';

const props = defineProps<{
    sale: {
        id: number;
        number: string;
        status: 'completed' | 'annulled';
        payment_type: 'cash' | 'credit';
        date: string;
        customer: string;
        customer_document: string;
        warehouse: string;
        notes: string | null;
        total: string;
        paid: string | null;
        balance: string | null;
        kilos: string;
        limit_override: boolean;
        created_by: string | null;
        annulled_at: string | null;
        annul_reason: string | null;
        items: { id: number; sku: string; name: string; unit: string; quantity: string; kilos: string; unit_price: string; line_total: string }[];
        installments: {
            id: number;
            number: number;
            due_date: string;
            amount: string;
            paid_amount: string;
            pending: string;
            state: 'paid' | 'overdue' | 'pending';
        }[];
    };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Ventas', href: '/ventas' },
    { title: props.sale.number, href: '#' },
];

const { can } = usePermissions();

const editingNumber = ref(false);
const numberForm = useForm({ number: props.sale.number });
const saveNumber = () =>
    numberForm.patch(route('sales.renumber', { sale: props.sale.id }), {
        preserveScroll: true,
        onSuccess: () => (editingNumber.value = false),
    });

const confirmAnnul = ref(false);
const form = useForm({ reason: '' });
const annul = () =>
    form.post(route('sales.annul', { sale: props.sale.id }), {
        preserveScroll: true,
        onSuccess: () => {
            confirmAnnul.value = false;
            form.reset();
        },
    });
const close = (open: boolean) => {
    if (!open) {
        confirmAnnul.value = false;
        form.reset();
        form.clearErrors();
    }
};
</script>

<template>
    <Head :title="`Venta ${sale.number}`" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageHeader :title="`Venta ${sale.number}`" :description="`${sale.customer} · ${formatDate(sale.date)}`">
            <template #actions>
                <Badge :variant="sale.payment_type === 'credit' ? 'warning' : 'secondary'">{{
                    sale.payment_type === 'credit' ? 'Crédito' : 'Contado'
                }}</Badge>
                <Badge :variant="sale.status === 'annulled' ? 'destructive' : 'success'">{{
                    sale.status === 'annulled' ? 'Anulada' : 'Vigente'
                }}</Badge>
                <Button variant="outline" as-child>
                    <a :href="route('sales.pdf', { sale: sale.id })" target="_blank"><Printer /> Imprimir / PDF</a>
                </Button>
                <Button v-if="sale.status === 'completed' && sale.payment_type === 'credit' && can('collections.create')" variant="outline" as-child>
                    <Link :href="route('collections.create', { sale: sale.id })"><HandCoins /> Registrar cobranza</Link>
                </Button>
                <Button v-if="can('sales.edit')" variant="outline" @click="editingNumber = true"><Pencil /> Editar n.º</Button>
                <Button v-if="sale.status === 'completed' && can('sales.annul')" variant="destructive" @click="confirmAnnul = true"
                    ><Ban /> Anular</Button
                >
            </template>
        </PageHeader>

        <div v-if="sale.status === 'completed'" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <Card class="p-4"><p class="tech-label text-muted-foreground">Total</p><p class="tabular font-display mt-1 text-xl font-semibold">{{ formatMoney(sale.total) }}</p></Card>
            <Card class="p-4"><p class="tech-label text-muted-foreground">Pagó</p><p class="tabular font-display mt-1 text-xl font-semibold text-success dark:text-emerald-400">{{ formatMoney(sale.paid) }}</p></Card>
            <Card class="p-4">
                <p class="tech-label text-muted-foreground">Saldo</p>
                <p class="tabular font-display mt-1 text-xl font-semibold" :class="Number(sale.balance) > 0 ? 'text-warning dark:text-amber-400' : ''">
                    {{ Number(sale.balance) > 0 ? formatMoney(sale.balance) : 'Pagado' }}
                </p>
            </Card>
            <Card class="p-4"><p class="tech-label text-muted-foreground">Kilos</p><p class="tabular font-display mt-1 text-xl font-semibold">{{ formatQuantity(sale.kilos) }} kg</p></Card>
        </div>

        <Card>
            <CardContent class="grid gap-4 pt-6 text-sm sm:grid-cols-2 lg:grid-cols-4">
                <div>
                    <p class="text-muted-foreground">Cliente</p>
                    <p class="font-medium">{{ sale.customer }}</p>
                    <p class="tabular text-xs text-muted-foreground uppercase">{{ sale.customer_document }}</p>
                </div>
                <div>
                    <p class="text-muted-foreground">Almacén de salida</p>
                    <p class="font-medium">{{ sale.warehouse }}</p>
                </div>
                <div>
                    <p class="text-muted-foreground">Registrada por</p>
                    <p class="font-medium">{{ sale.created_by ?? '—' }}</p>
                </div>
                <div v-if="sale.limit_override">
                    <p class="text-muted-foreground">Autorización</p>
                    <p class="font-medium text-warning">Superó el límite de crédito (autorizado)</p>
                </div>
                <div v-if="sale.annulled_at" class="sm:col-span-2">
                    <p class="text-muted-foreground">Anulada el {{ formatDateTime(sale.annulled_at) }}</p>
                    <p class="font-medium">{{ sale.annul_reason }}</p>
                </div>
                <div v-if="sale.notes" class="sm:col-span-2 lg:col-span-4">
                    <p class="text-muted-foreground">Observaciones</p>
                    <p>{{ sale.notes }}</p>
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
                        <TableHead class="text-right">Kilos</TableHead>
                        <TableHead class="text-right">Precio unitario</TableHead>
                        <TableHead class="text-right">Importe</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="item in sale.items" :key="item.id">
                        <TableCell class="tabular font-medium">{{ item.sku }}</TableCell>
                        <TableCell>{{ item.name }}</TableCell>
                        <TableCell class="tabular text-right">{{ formatQuantity(item.quantity) }} {{ item.unit }}</TableCell>
                        <TableCell class="tabular text-right">{{ Number(item.kilos) > 0 ? `${formatQuantity(item.kilos)} kg` : '—' }}</TableCell>
                        <TableCell class="tabular text-right">{{ formatMoney(item.unit_price) }}</TableCell>
                        <TableCell class="tabular text-right">{{ formatMoney(item.line_total) }}</TableCell>
                    </TableRow>
                </TableBody>
                <TableFooter>
                    <TableRow>
                        <TableCell colspan="3" class="text-right font-semibold">Total</TableCell>
                        <TableCell class="tabular text-right font-semibold">{{ formatQuantity(sale.kilos) }} kg</TableCell>
                        <TableCell />
                        <TableCell class="tabular text-right font-semibold">{{ formatMoney(sale.total) }}</TableCell>
                    </TableRow>
                </TableFooter>
            </Table>
        </Card>

        <Card v-if="sale.payment_type === 'credit'">
            <CardContent class="pt-6"><h2 class="text-sm font-medium">Cronograma de cuotas</h2></CardContent>
            <Table>
                <TableHeader>
                    <TableRow class="hover:bg-transparent">
                        <TableHead>Cuota</TableHead>
                        <TableHead>Vencimiento</TableHead>
                        <TableHead class="text-right">Importe</TableHead>
                        <TableHead class="text-right">Pagado</TableHead>
                        <TableHead class="text-right">Pendiente</TableHead>
                        <TableHead>Estado</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="i in sale.installments" :key="i.id">
                        <TableCell class="tabular font-medium">{{ i.number }}</TableCell>
                        <TableCell class="tabular">{{ formatDate(i.due_date) }}</TableCell>
                        <TableCell class="tabular text-right">{{ formatMoney(i.amount) }}</TableCell>
                        <TableCell class="tabular text-right">{{ formatMoney(i.paid_amount) }}</TableCell>
                        <TableCell class="tabular text-right">{{ formatMoney(i.pending) }}</TableCell>
                        <TableCell><InstallmentStateBadge :state="i.state" :annulled="sale.status === 'annulled'" /></TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </Card>

        <ConfirmDialog
            :open="editingNumber"
            title="Editar número de comprobante"
            description="Es la numeración interna de esta venta. Debe ser única; el cambio queda en la auditoría."
            confirm-label="Guardar número"
            :processing="numberForm.processing"
            @update:open="(o: boolean) => { if (!o) { editingNumber = false; numberForm.reset(); numberForm.clearErrors(); } }"
            @confirm="saveNumber"
        >
            <div class="grid gap-2">
                <Label for="sale-number">N.º de comprobante</Label>
                <Input id="sale-number" v-model="numberForm.number" maxlength="20" autocomplete="off" @keydown.enter.prevent="saveNumber" />
                <InputError :message="numberForm.errors.number" />
            </div>
        </ConfirmDialog>

        <ConfirmDialog
            :open="confirmAnnul"
            title="Anular venta"
            description="Se devolverá el stock al almacén. Si la venta tiene cobranzas vigentes, anúlalas primero."
            confirm-label="Anular venta"
            destructive
            :processing="form.processing"
            @update:open="close"
            @confirm="annul"
        >
            <div class="grid gap-2">
                <Label for="annul-reason">Motivo de la anulación</Label>
                <Input id="annul-reason" v-model="form.reason" autocomplete="off" />
                <InputError :message="form.errors.reason" />
            </div>
        </ConfirmDialog>
    </AppLayout>
</template>
