<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatMoney, formatQuantity } from '@/lib/format';
import type { BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { LoaderCircle, Plus, Trash2 } from 'lucide-vue-next';
import { computed, watch } from 'vue';

type Line = { product_id: string; quantity: string; unit_price: string; empties_in: string; empties_sold: string; loaned: string };

const props = defineProps<{
    suggested_number: string;
    customers: { id: number; label: string; credit_limit: string; price_tier: string; price_per_kg: string | null; outstanding: string }[];
    warehouses: { id: number; name: string }[];
    products: { id: number; label: string; unit: string; price: string; wholesale_price: string | null; is_inventoried: boolean; weight_kg: string | null }[];
    credit: { max_installments: number; default_interval_days: number; can_override: boolean };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Ventas', href: '/ventas' },
    { title: 'Nueva', href: '#' },
];

// Fecha local de hoy (YYYY-MM-DD) sin corrimientos por zona horaria.
const today = new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10);
const emptyLine = (): Line => ({ product_id: '', quantity: '1', unit_price: '', empties_in: '', empties_sold: '', loaned: '' });

const form = useForm({
    number: props.suggested_number,
    customer_id: '',
    warehouse_id: String(props.warehouses[0]?.id ?? ''),
    sale_date: today,
    plate: '',
    pay_cash: '',
    pay_bank: '',
    pay_fise: '',
    bank: 'BCP',
    payment_type: 'cash',
    installments: '3',
    interval_days: String(props.credit.default_interval_days),
    limit_override: false as boolean,
    notes: '',
    items: [emptyLine()] as Line[],
});

const isCredit = computed(() => form.payment_type === 'credit');
const customer = computed(() => props.customers.find((c) => String(c.id) === form.customer_id));

// Precio según la lista del cliente; si el producto no tiene mayorista se usa el público.
// Si el cliente tiene precio por kilo y el balón tiene peso, el precio es peso × precio por kilo (todo se vende en kilos).
const priceFor = (product: { price: string; wholesale_price: string | null; weight_kg?: string | null }) => {
    const perKg = Number(customer.value?.price_per_kg ?? 0);
    const weight = Number(product.weight_kg ?? 0);
    if (perKg > 0 && weight > 0) return (Math.round(perKg * weight * 100) / 100).toFixed(2);
    return String(customer.value?.price_tier === 'wholesale' && product.wholesale_price !== null ? product.wholesale_price : product.price);
};

watch(
    () => form.customer_id,
    () =>
        form.items.forEach((line) => {
            const product = props.products.find((p) => String(p.id) === line.product_id);
            if (product) line.unit_price = priceFor(product);
        }),
);

const addLine = () => form.items.push(emptyLine());
const removeLine = (i: number) => {
    if (form.items.length > 1) form.items.splice(i, 1);
};
const pickProduct = (line: Line, id: string) => {
    line.product_id = id;
    const product = props.products.find((p) => String(p.id) === id);
    if (product) line.unit_price = priceFor(product);
};
const isCylinder = (id: string) => Number(props.products.find((p) => String(p.id) === id)?.weight_kg ?? 0) >= 3;
const unitOf = (id: string) => props.products.find((p) => String(p.id) === id)?.unit ?? '';

/** Totales referenciales en pantalla; el servidor recalcula con precisión decimal. */
const lineTotal = (l: Line) => (Number(l.quantity) || 0) * (Number(l.unit_price) || 0);
const total = computed(() => form.items.reduce((s, l) => s + lineTotal(l), 0));
const lineKilos = (l: Line) => (Number(l.quantity) || 0) * Number(props.products.find((p) => String(p.id) === l.product_id)?.weight_kg ?? 0);
const totalKilos = computed(() => form.items.reduce((s, l) => s + lineKilos(l), 0));

const paid = computed(() => (Number(form.pay_cash) || 0) + (Number(form.pay_bank) || 0) + (Number(form.pay_fise) || 0));
const balanceDue = computed(() => total.value - paid.value);
const payMismatch = computed(() => !isCredit.value && paid.value > 0 && Math.abs(balanceDue.value) > 0.004);

const projected = computed(() => (customer.value ? Number(customer.value.outstanding) + total.value : 0));
const exceeds = computed(() => isCredit.value && !!customer.value && projected.value > Number(customer.value.credit_limit));

const errors = computed(() => form.errors as Record<string, string>);
const itemError = (i: number, field: string) => errors.value[`items.${i}.${field}`];

const submit = () => {
    form.transform((d) => {
        const data: Record<string, unknown> = { ...d };
        if (!(Number(d.pay_bank) > 0)) delete data.bank;
        if (d.payment_type !== 'credit') {
            delete data.installments;
            delete data.interval_days;
            delete data.limit_override;
        }
        return data as typeof d;
    }).post(route('sales.store'), { preserveScroll: true });
};
</script>

<template>
    <Head title="Nueva venta" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageHeader
            title="Nueva venta"
            description="Al registrar la venta se descuenta el stock. Si es a crédito, se generan cuotas iguales sin interés."
        />

        <form class="max-w-5xl" @submit.prevent="submit">
            <Card>
                <CardContent class="grid gap-5 pt-6">
                    <div class="grid gap-2 sm:max-w-xs">
                        <Label for="number">N.º de comprobante</Label>
                        <Input id="number" v-model="form.number" maxlength="20" autocomplete="off" class="font-mono" />
                        <p class="text-xs text-muted-foreground">Numeración interna sugerida; puedes editarla. Déjala vacía para usar la siguiente.</p>
                        <InputError :message="form.errors.number" />
                    </div>

                    <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                        <div class="grid gap-2 lg:col-span-2">
                            <Label for="customer_id">Cliente</Label>
                            <NativeSelect id="customer_id" v-model="form.customer_id">
                                <option value="" disabled>Selecciona un cliente</option>
                                <option v-for="c in customers" :key="c.id" :value="String(c.id)">{{ c.label }}</option>
                            </NativeSelect>
                            <InputError :message="form.errors.customer_id" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="warehouse_id">Almacén de salida</Label>
                            <NativeSelect id="warehouse_id" v-model="form.warehouse_id">
                                <option v-for="w in warehouses" :key="w.id" :value="String(w.id)">{{ w.name }}</option>
                            </NativeSelect>
                            <InputError :message="form.errors.warehouse_id" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="sale_date">Fecha</Label>
                            <Input id="sale_date" v-model="form.sale_date" type="date" :max="today" required />
                            <InputError :message="form.errors.sale_date" />
                        </div>
                    </div>

                    <div class="grid gap-2 sm:max-w-xs">
                        <Label for="plate">Placa del vehículo (opcional)</Label>
                        <Input id="plate" v-model="form.plate" maxlength="15" autocomplete="off" class="font-mono uppercase" placeholder="F6S974" />
                        <InputError :message="form.errors.plate" />
                    </div>

                    <div class="grid gap-5 sm:grid-cols-3">
                        <div class="grid gap-2">
                            <Label for="payment_type">Forma de pago</Label>
                            <NativeSelect id="payment_type" v-model="form.payment_type">
                                <option value="cash">Contado</option>
                                <option value="credit">Crédito</option>
                            </NativeSelect>
                            <InputError :message="form.errors.payment_type" />
                        </div>
                        <template v-if="isCredit">
                            <div class="grid gap-2">
                                <Label for="installments">Número de cuotas (máx. {{ credit.max_installments }})</Label>
                                <Input
                                    id="installments"
                                    v-model="form.installments"
                                    type="number"
                                    min="1"
                                    :max="credit.max_installments"
                                    step="1"
                                    inputmode="numeric"
                                />
                                <InputError :message="form.errors.installments" />
                            </div>
                            <div class="grid gap-2">
                                <Label for="interval_days">Días entre cuotas</Label>
                                <Input id="interval_days" v-model="form.interval_days" type="number" min="1" max="365" step="1" inputmode="numeric" />
                                <InputError :message="form.errors.interval_days" />
                            </div>
                        </template>
                    </div>

                    <div v-if="isCredit && customer" class="rounded-md border bg-muted/40 p-3 text-sm">
                        <p>
                            Límite de crédito: <strong class="tabular">{{ formatMoney(customer.credit_limit) }}</strong> · Saldo actual:
                            <strong class="tabular">{{ formatMoney(customer.outstanding) }}</strong> · Con esta venta:
                            <strong class="tabular" :class="exceeds ? 'text-destructive' : ''">{{ formatMoney(projected) }}</strong>
                        </p>
                        <p v-if="exceeds" class="mt-1 text-destructive">Esta venta supera el límite de crédito del cliente.</p>
                        <Label
                            v-if="exceeds && credit.can_override"
                            for="limit_override"
                            class="mt-3 flex cursor-pointer items-center gap-3 font-normal"
                        >
                            <Checkbox
                                id="limit_override"
                                :model-value="form.limit_override"
                                @update:model-value="form.limit_override = $event === true"
                            />
                            Autorizo superar el límite de crédito (quedará registrado)
                        </Label>
                    </div>
                    <InputError :message="errors.credit" />
                    <InputError :message="errors.sale" />

                    <!-- Detalle -->
                    <div class="grid gap-3">
                        <div class="flex items-center justify-between">
                            <h2 class="text-sm font-medium">Detalle</h2>
                            <Button type="button" variant="outline" size="sm" @click="addLine"><Plus /> Agregar producto</Button>
                        </div>
                        <InputError :message="form.errors.items" />

                        <div
                            v-for="(line, index) in form.items"
                            :key="index"
                            class="grid gap-3 rounded-md border p-3 sm:grid-cols-[1fr_7rem_8rem_7rem_auto] sm:items-start"
                        >
                            <div class="grid gap-1">
                                <Label :for="`product-${index}`" class="sm:sr-only">Producto</Label>
                                <NativeSelect :id="`product-${index}`" :model-value="line.product_id" @update:model-value="pickProduct(line, $event)">
                                    <option value="" disabled>Producto</option>
                                    <option v-for="p in products" :key="p.id" :value="String(p.id)">{{ p.label }}</option>
                                </NativeSelect>
                                <InputError :message="itemError(index, 'product_id')" />
                            </div>
                            <div class="grid gap-1">
                                <Label :for="`qty-${index}`" class="sm:sr-only">Cantidad</Label>
                                <Input
                                    :id="`qty-${index}`"
                                    v-model="line.quantity"
                                    type="number"
                                    step="0.001"
                                    min="0.001"
                                    inputmode="decimal"
                                    placeholder="Cantidad"
                                />
                                <span v-if="unitOf(line.product_id)" class="text-xs text-muted-foreground">{{ unitOf(line.product_id) }}</span>
                                <InputError :message="itemError(index, 'quantity')" />
                            </div>
                            <div class="grid gap-1">
                                <Label :for="`price-${index}`" class="sm:sr-only">Precio unitario</Label>
                                <Input
                                    :id="`price-${index}`"
                                    v-model="line.unit_price"
                                    type="number"
                                    step="0.01"
                                    min="0"
                                    inputmode="decimal"
                                    placeholder="Precio unit."
                                />
                                <InputError :message="itemError(index, 'unit_price')" />
                            </div>
                            <p class="tabular pt-2 text-right text-sm font-medium">
                                {{ formatMoney(lineTotal(line)) }}
                                <span v-if="lineKilos(line) > 0" class="block text-xs font-normal text-muted-foreground">{{ formatQuantity(lineKilos(line)) }} kg</span>
                            </p>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                :disabled="form.items.length === 1"
                                :aria-label="`Quitar línea ${index + 1}`"
                                title="Quitar"
                                @click="removeLine(index)"
                            >
                                <Trash2 class="text-destructive" />
                            </Button>

                            <div v-if="isCylinder(line.product_id)" class="grid gap-3 border-t pt-3 sm:col-span-full sm:grid-cols-3">
                                <div class="grid gap-1">
                                    <Label :for="`ein-${index}`" class="text-xs">Vacíos que devuelve (entrada)</Label>
                                    <Input :id="`ein-${index}`" v-model="line.empties_in" type="number" min="0" step="1" inputmode="numeric" />
                                </div>
                                <div class="grid gap-1">
                                    <Label :for="`esold-${index}`" class="text-xs">Bal. vendidos (envases vacíos que compra)</Label>
                                    <Input :id="`esold-${index}`" v-model="line.empties_sold" type="number" min="0" step="1" inputmode="numeric" />
                                </div>
                                <div class="grid gap-1">
                                    <Label :for="`loan-${index}`" class="text-xs">Bal. falta (prestados al cliente)</Label>
                                    <Input :id="`loan-${index}`" v-model="line.loaned" type="number" min="0" step="1" inputmode="numeric" />
                                </div>
                            </div>
                        </div>

                        <p class="tabular text-right text-base font-semibold">
                            <span v-if="totalKilos > 0" class="mr-4 text-sm font-normal text-muted-foreground">{{ formatQuantity(totalKilos) }} kg</span>Total: {{ formatMoney(total) }}
                        </p>
                    </div>

                    <!-- Liquidación: cómo paga el cliente (efectivo, banco, vales FISE) -->
                    <div class="grid gap-3 rounded-md border p-3">
                        <h2 class="text-sm font-medium">{{ isCredit ? 'A cuenta entregado ahora (opcional)' : 'Forma de cancelación' }}</h2>
                        <div class="grid gap-3 sm:grid-cols-4">
                            <div class="grid gap-1">
                                <Label for="pay_cash">Efectivo</Label>
                                <Input id="pay_cash" v-model="form.pay_cash" type="number" step="0.01" min="0" inputmode="decimal" />
                                <InputError :message="errors.pay_cash" />
                            </div>
                            <div class="grid gap-1">
                                <Label for="pay_bank">Depósito / transferencia</Label>
                                <Input id="pay_bank" v-model="form.pay_bank" type="number" step="0.01" min="0" inputmode="decimal" />
                                <InputError :message="errors.pay_bank" />
                            </div>
                            <div class="grid gap-1">
                                <Label for="pay_fise">Vales FISE</Label>
                                <Input id="pay_fise" v-model="form.pay_fise" type="number" step="0.01" min="0" inputmode="decimal" />
                                <InputError :message="errors.pay_fise" />
                            </div>
                            <div v-if="Number(form.pay_bank) > 0" class="grid gap-1">
                                <Label for="bank">Banco</Label>
                                <NativeSelect id="bank" v-model="form.bank">
                                    <option>BCP</option>
                                    <option>BBVA</option>
                                    <option>Interbank</option>
                                    <option>Otro</option>
                                </NativeSelect>
                            </div>
                        </div>
                        <p class="tabular text-sm text-muted-foreground">
                            Recibido: <strong>{{ formatMoney(paid) }}</strong> · Saldo:
                            <strong :class="payMismatch ? 'text-destructive' : ''">{{ formatMoney(Math.max(balanceDue, 0)) }}</strong>
                            <span v-if="!isCredit && paid === 0"> — si lo dejas vacío se toma todo como efectivo.</span>
                            <span v-if="payMismatch" class="text-destructive"> — la suma debe ser igual al total.</span>
                        </p>
                    </div>

                    <div class="grid gap-2">
                        <Label for="notes">Observaciones (opcional)</Label>
                        <Textarea id="notes" v-model="form.notes" rows="2" />
                        <InputError :message="form.errors.notes" />
                    </div>

                    <div class="flex items-center gap-3">
                        <Button type="submit" :disabled="form.processing">
                            <LoaderCircle v-if="form.processing" class="animate-spin" />
                            Registrar venta
                        </Button>
                        <Button variant="outline" as-child>
                            <Link :href="route('sales.index')">Cancelar</Link>
                        </Button>
                    </div>
                </CardContent>
            </Card>
        </form>
    </AppLayout>
</template>
