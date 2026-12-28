<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatMoney } from '@/lib/format';
import type { BreadcrumbItem, SelectOption } from '@/types';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { LoaderCircle } from 'lucide-vue-next';
import { computed } from 'vue';

const props = defineProps<{
    sales: { id: number; label: string; pending: string }[];
    methods: SelectOption[];
    selectedSale: number | null;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Cobranzas', href: '/cobranzas' },
    { title: 'Nueva', href: '#' },
];

// Fecha local de hoy (YYYY-MM-DD) sin corrimientos por zona horaria.
const today = new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10);

const form = useForm({
    sale_id: props.selectedSale && props.sales.some((s) => s.id === props.selectedSale) ? String(props.selectedSale) : '',
    collection_date: today,
    number: '',
    cash_amount: '',
    bank_amount: '',
    fise_amount: '',
    bank: 'BCP',
    reference: '',
    notes: '',
});

const sale = computed(() => props.sales.find((s) => String(s.id) === form.sale_id));
const paid = computed(() => (Number(form.cash_amount) || 0) + (Number(form.bank_amount) || 0) + (Number(form.fise_amount) || 0));
const payAll = () => {
    if (sale.value) {
        form.cash_amount = sale.value.pending;
        form.bank_amount = '';
        form.fise_amount = '';
    }
};
const errors = computed(() => form.errors as Record<string, string>);
const submit = () => form.post(route('collections.store'), { preserveScroll: true });
</script>

<template>
    <Head title="Nueva cobranza" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageHeader
            title="Nueva cobranza"
            description="El pago se aplica a las cuotas más antiguas primero. No puede superar el saldo de la venta."
        />

        <form class="max-w-2xl" @submit.prevent="submit">
            <Card>
                <CardContent class="grid gap-5 pt-6">
                    <div class="grid gap-2">
                        <Label for="sale_id">Venta a crédito</Label>
                        <NativeSelect id="sale_id" v-model="form.sale_id">
                            <option value="" disabled>Selecciona una venta con saldo</option>
                            <option v-for="s in sales" :key="s.id" :value="String(s.id)">{{ s.label }} · saldo {{ formatMoney(s.pending) }}</option>
                        </NativeSelect>
                        <InputError :message="form.errors.sale_id" />
                        <p v-if="sales.length === 0" class="text-sm text-muted-foreground">No hay ventas a crédito con saldo pendiente.</p>
                    </div>

                    <div class="grid gap-5 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="number">N.º de comprobante de caja</Label>
                            <Input id="number" v-model="form.number" maxlength="20" autocomplete="off" class="font-mono" placeholder="Automático (R-000000)" />
                            <p class="text-xs text-muted-foreground">Puedes escribir el correlativo del talonario físico.</p>
                            <InputError :message="form.errors.number" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="collection_date">Fecha</Label>
                            <Input id="collection_date" v-model="form.collection_date" type="date" :max="today" required />
                            <InputError :message="form.errors.collection_date" />
                        </div>
                    </div>

                    <div class="grid gap-3 rounded-md border p-3">
                        <div class="flex items-center justify-between">
                            <h2 class="text-sm font-medium">Pago recibido</h2>
                            <Button v-if="sale" type="button" variant="outline" size="sm" @click="payAll">Pagar saldo total</Button>
                        </div>
                        <div class="grid gap-3 sm:grid-cols-3">
                            <div class="grid gap-1">
                                <Label for="cash_amount">Efectivo</Label>
                                <Input id="cash_amount" v-model="form.cash_amount" type="number" step="0.01" min="0" inputmode="decimal" />
                                <InputError :message="errors.cash_amount" />
                            </div>
                            <div class="grid gap-1">
                                <Label for="bank_amount">Depósito / transferencia</Label>
                                <Input id="bank_amount" v-model="form.bank_amount" type="number" step="0.01" min="0" inputmode="decimal" />
                                <InputError :message="errors.bank_amount" />
                            </div>
                            <div class="grid gap-1">
                                <Label for="fise_amount">Vales FISE</Label>
                                <Input id="fise_amount" v-model="form.fise_amount" type="number" step="0.01" min="0" inputmode="decimal" />
                                <InputError :message="errors.fise_amount" />
                            </div>
                        </div>
                        <div v-if="Number(form.bank_amount) > 0" class="grid gap-2 sm:max-w-xs">
                            <Label for="bank">Banco</Label>
                            <NativeSelect id="bank" v-model="form.bank">
                                <option>BCP</option>
                                <option>BBVA</option>
                                <option>Interbank</option>
                                <option>Otro</option>
                            </NativeSelect>
                        </div>
                        <p class="tabular text-sm text-muted-foreground">
                            Total del pago: <strong>{{ formatMoney(paid) }}</strong>
                            <span v-if="sale"> · Saldo de la venta: {{ formatMoney(sale.pending) }} · Quedaría: {{ formatMoney(Math.max(Number(sale.pending) - paid, 0)) }}</span>
                        </p>
                        <InputError :message="errors.amount" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="reference">Referencia / N.º de operación (opcional)</Label>
                        <Input id="reference" v-model="form.reference" autocomplete="off" />
                        <InputError :message="form.errors.reference" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="notes">Observaciones (opcional)</Label>
                        <Textarea id="notes" v-model="form.notes" rows="2" />
                        <InputError :message="form.errors.notes" />
                    </div>

                    <div class="flex items-center gap-3">
                        <Button type="submit" :disabled="form.processing">
                            <LoaderCircle v-if="form.processing" class="animate-spin" />
                            Registrar cobranza
                        </Button>
                        <Button variant="outline" as-child>
                            <Link :href="route('collections.index')">Cancelar</Link>
                        </Button>
                    </div>
                </CardContent>
            </Card>
        </form>
    </AppLayout>
</template>
