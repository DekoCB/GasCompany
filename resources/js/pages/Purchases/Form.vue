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
import type { BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { LoaderCircle, Plus, Trash2 } from 'lucide-vue-next';
import { computed } from 'vue';

type Line = {
    product_id: string;
    quantity: string;
    unit_cost: string;
};

interface EditablePurchase {
    id: number;
    number: string;
    supplier_id: number;
    warehouse_id: number;
    purchase_date: string;
    supplier_document: string | null;
    payment_type: string;
    due_date: string | null;
    notes: string | null;
    items: { product_id: number; quantity: string; unit_cost: string }[];
}

const props = defineProps<{
    purchase: EditablePurchase | null;
    suppliers: { id: number; name: string }[];
    warehouses: { id: number; name: string }[];
    products: { id: number; label: string; unit: string }[];
}>();

const isEdit = props.purchase !== null;
const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Compras', href: '/compras' },
    { title: isEdit ? `Editar ${props.purchase?.number}` : 'Nueva', href: '#' },
];

// Fecha local de hoy (YYYY-MM-DD) sin corrimientos por zona horaria.
const today = new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10);

const emptyLine = (): Line => ({ product_id: '', quantity: '1', unit_cost: '' });

const form = useForm({
    supplier_id: props.purchase ? String(props.purchase.supplier_id) : '',
    warehouse_id: props.purchase ? String(props.purchase.warehouse_id) : String(props.warehouses[0]?.id ?? ''),
    purchase_date: props.purchase?.purchase_date ?? today,
    supplier_document: props.purchase?.supplier_document ?? '',
    payment_type: props.purchase?.payment_type ?? 'cash',
    due_date: props.purchase?.due_date ?? '',
    notes: props.purchase?.notes ?? '',
    items: (props.purchase?.items.map((i) => ({
        product_id: String(i.product_id),
        quantity: String(i.quantity),
        unit_cost: String(i.unit_cost),
    })) ?? [emptyLine()]) as Line[],
});

const addLine = () => form.items.push(emptyLine());
const removeLine = (index: number) => {
    if (form.items.length > 1) form.items.splice(index, 1);
};

const unitOf = (productId: string) => props.products.find((p) => String(p.id) === productId)?.unit ?? '';

/** Total referencial en pantalla; el servidor recalcula con precisión decimal al guardar. */
const lineTotal = (l: Line) => (Number(l.quantity) || 0) * (Number(l.unit_cost) || 0);
const total = computed(() => form.items.reduce((sum, l) => sum + lineTotal(l), 0));

const itemError = (index: number, field: string) => (form.errors as Record<string, string>)[`items.${index}.${field}`];

const submit = () => {
    if (props.purchase) {
        form.put(route('purchases.update', { purchase: props.purchase.id }), { preserveScroll: true });
    } else {
        form.post(route('purchases.store'), { preserveScroll: true });
    }
};
</script>

<template>
    <Head :title="isEdit ? 'Editar compra' : 'Nueva compra'" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageHeader
            :title="isEdit ? `Editar compra ${purchase?.number}` : 'Nueva compra'"
            description="Se guarda como borrador. El stock solo cambia cuando confirmes la recepción."
        />

        <form class="max-w-5xl" @submit.prevent="submit">
            <Card>
                <CardContent class="grid gap-5 pt-6">
                    <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                        <div class="grid gap-2 lg:col-span-2">
                            <Label for="supplier_id">Proveedor</Label>
                            <NativeSelect id="supplier_id" v-model="form.supplier_id">
                                <option value="" disabled>Selecciona un proveedor</option>
                                <option v-for="s in suppliers" :key="s.id" :value="String(s.id)">{{ s.name }}</option>
                            </NativeSelect>
                            <InputError :message="form.errors.supplier_id" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="warehouse_id">Almacén de destino</Label>
                            <NativeSelect id="warehouse_id" v-model="form.warehouse_id">
                                <option v-for="w in warehouses" :key="w.id" :value="String(w.id)">{{ w.name }}</option>
                            </NativeSelect>
                            <InputError :message="form.errors.warehouse_id" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="purchase_date">Fecha</Label>
                            <Input id="purchase_date" v-model="form.purchase_date" type="date" :max="today" required />
                            <InputError :message="form.errors.purchase_date" />
                        </div>
                    </div>

                    <div class="grid gap-2 sm:max-w-sm">
                        <Label for="supplier_document">Comprobante del proveedor (opcional)</Label>
                        <Input id="supplier_document" v-model="form.supplier_document" placeholder="Ej. F001-00123" autocomplete="off" />
                        <InputError :message="form.errors.supplier_document" />
                    </div>

                    <div class="grid gap-4 sm:grid-cols-3">
                        <div class="grid gap-2">
                            <Label for="payment_type">Forma de pago</Label>
                            <NativeSelect id="payment_type" v-model="form.payment_type">
                                <option value="cash">Contado</option>
                                <option value="credit">Crédito</option>
                            </NativeSelect>
                            <InputError :message="form.errors.payment_type" />
                        </div>
                        <div v-if="form.payment_type === 'credit'" class="grid gap-2">
                            <Label for="due_date">Fecha de vencimiento</Label>
                            <Input id="due_date" v-model="form.due_date" type="date" />
                            <InputError :message="form.errors.due_date" />
                        </div>
                    </div>

                    <!-- Detalle -->
                    <div class="grid gap-3">
                        <div class="flex items-center justify-between">
                            <h2 class="text-sm font-medium">Detalle</h2>
                            <Button type="button" variant="outline" size="sm" @click="addLine"><Plus /> Agregar producto</Button>
                        </div>
                        <InputError :message="form.errors.items" />
                        <InputError :message="(form.errors as Record<string, string>).purchase" />

                        <div
                            v-for="(line, index) in form.items"
                            :key="index"
                            class="grid gap-3 rounded-md border p-3 sm:grid-cols-[1fr_7rem_8rem_7rem_auto] sm:items-start"
                        >
                            <div class="grid gap-1">
                                <Label :for="`product-${index}`" class="sm:sr-only">Producto</Label>
                                <NativeSelect :id="`product-${index}`" v-model="line.product_id">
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
                                <Label :for="`cost-${index}`" class="sm:sr-only">Costo unitario</Label>
                                <Input
                                    :id="`cost-${index}`"
                                    v-model="line.unit_cost"
                                    type="number"
                                    step="0.0001"
                                    min="0"
                                    inputmode="decimal"
                                    placeholder="Costo unit."
                                />
                                <InputError :message="itemError(index, 'unit_cost')" />
                            </div>
                            <p class="tabular pt-2 text-right text-sm font-medium">{{ formatMoney(lineTotal(line)) }}</p>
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
                        </div>

                        <p class="tabular text-right text-base font-semibold">Total: {{ formatMoney(total) }}</p>
                    </div>

                    <div class="grid gap-2">
                        <Label for="notes">Observaciones (opcional)</Label>
                        <Textarea id="notes" v-model="form.notes" rows="2" />
                        <InputError :message="form.errors.notes" />
                    </div>

                    <div class="flex items-center gap-3">
                        <Button type="submit" :disabled="form.processing">
                            <LoaderCircle v-if="form.processing" class="animate-spin" />
                            {{ isEdit ? 'Guardar cambios' : 'Guardar borrador' }}
                        </Button>
                        <Button variant="outline" as-child>
                            <Link :href="isEdit && purchase ? route('purchases.show', { purchase: purchase.id }) : route('purchases.index')"
                                >Cancelar</Link
                            >
                        </Button>
                    </div>
                </CardContent>
            </Card>
        </form>
    </AppLayout>
</template>
