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
    amount: '',
    method: props.methods[0]?.value ?? 'cash',
    reference: '',
    notes: '',
});

const sale = computed(() => props.sales.find((s) => String(s.id) === form.sale_id));
const payAll = () => {
    if (sale.value) form.amount = sale.value.pending;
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
                            <Label for="amount">Monto (S/)</Label>
                            <div class="flex gap-2">
                                <Input id="amount" v-model="form.amount" type="number" step="0.01" min="0.01" inputmode="decimal" required />
                                <Button v-if="sale" type="button" variant="outline" class="shrink-0" @click="payAll">Saldo total</Button>
                            </div>
                            <p v-if="sale" class="text-xs text-muted-foreground">Saldo pendiente: {{ formatMoney(sale.pending) }}</p>
                            <InputError :message="errors.amount" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="collection_date">Fecha</Label>
                            <Input id="collection_date" v-model="form.collection_date" type="date" :max="today" required />
                            <InputError :message="form.errors.collection_date" />
                        </div>
                    </div>

                    <div class="grid gap-5 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="method">Medio de pago</Label>
                            <NativeSelect id="method" v-model="form.method">
                                <option v-for="m in methods" :key="m.value" :value="m.value">{{ m.label }}</option>
                            </NativeSelect>
                            <InputError :message="form.errors.method" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="reference">Referencia (opcional)</Label>
                            <Input id="reference" v-model="form.reference" placeholder="N.º de operación" autocomplete="off" />
                            <InputError :message="form.errors.reference" />
                        </div>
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
