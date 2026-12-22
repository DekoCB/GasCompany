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
import { formatQuantity } from '@/lib/format';
import type { BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { LoaderCircle, Plus, Send, Trash2 } from 'lucide-vue-next';
import { computed } from 'vue';

type Line = { product_id: string; quantity: string };

const props = defineProps<{
    customers: { id: number; label: string }[];
    warehouses: { id: number; name: string }[];
    products: { id: number; label: string; unit: string; weight_kg: string | null }[];
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Pedidos', href: '/pedidos' },
    { title: 'Nuevo', href: '#' },
];

const emptyLine = (): Line => ({ product_id: '', quantity: '1' });
const form = useForm({
    customer_id: '',
    warehouse_id: String(props.warehouses[0]?.id ?? ''),
    notes: '',
    items: [emptyLine()] as Line[],
});

const addLine = () => form.items.push(emptyLine());
const removeLine = (i: number) => {
    if (form.items.length > 1) form.items.splice(i, 1);
};
const productOf = (id: string) => props.products.find((p) => String(p.id) === id);
const kilos = (l: Line) => (Number(l.quantity) || 0) * Number(productOf(l.product_id)?.weight_kg ?? 0);
const totalKilos = computed(() => form.items.reduce((s, l) => s + kilos(l), 0));
const errors = computed(() => form.errors as Record<string, string>);
const itemError = (i: number, field: string) => errors.value[`items.${i}.${field}`];

const submit = () => form.post(route('orders.store'), { preserveScroll: true });
</script>

<template>
    <Head title="Nuevo pedido" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageHeader title="Nuevo pedido" description="Indica el cliente y los productos. Los precios se toman de la lista del cliente y el pedido pasa a Caja para su cobro." />

        <form class="max-w-4xl" @submit.prevent="submit">
            <Card>
                <CardContent class="grid gap-5 pt-6">
                    <div class="grid gap-5 sm:grid-cols-3">
                        <div class="grid gap-2 sm:col-span-2">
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
                    </div>
                    <InputError :message="errors.order" />

                    <div class="grid gap-3">
                        <div class="flex items-center justify-between">
                            <h2 class="text-sm font-medium">Productos del pedido</h2>
                            <Button type="button" variant="outline" size="sm" @click="addLine"><Plus /> Agregar producto</Button>
                        </div>
                        <InputError :message="form.errors.items" />

                        <div v-for="(line, index) in form.items" :key="index" class="grid gap-3 rounded-md border p-3 sm:grid-cols-[1fr_8rem_auto] sm:items-start">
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
                                <Input :id="`qty-${index}`" v-model="line.quantity" type="number" step="0.001" min="0.001" inputmode="decimal" placeholder="Cantidad" />
                                <span v-if="productOf(line.product_id)" class="text-xs text-muted-foreground">
                                    {{ productOf(line.product_id)?.unit }}<template v-if="kilos(line) > 0"> · {{ formatQuantity(kilos(line)) }} kg</template>
                                </span>
                                <InputError :message="itemError(index, 'quantity')" />
                            </div>
                            <Button type="button" variant="ghost" size="icon" :disabled="form.items.length === 1" :aria-label="`Quitar línea ${index + 1}`" title="Quitar" @click="removeLine(index)">
                                <Trash2 class="text-destructive" />
                            </Button>
                        </div>
                        <p v-if="totalKilos > 0" class="tabular text-right text-sm text-muted-foreground">Total: {{ formatQuantity(totalKilos) }} kg</p>
                    </div>

                    <div class="grid gap-2">
                        <Label for="notes">Observaciones (opcional)</Label>
                        <Textarea id="notes" v-model="form.notes" rows="2" />
                        <InputError :message="form.errors.notes" />
                    </div>

                    <div class="flex items-center gap-3">
                        <Button type="submit" :disabled="form.processing">
                            <LoaderCircle v-if="form.processing" class="animate-spin" />
                            <Send v-else /> Enviar a caja
                        </Button>
                        <Button variant="outline" as-child><Link :href="route('orders.index')">Cancelar</Link></Button>
                    </div>
                </CardContent>
            </Card>
        </form>
    </AppLayout>
</template>
