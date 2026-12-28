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
import type { BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { LoaderCircle } from 'lucide-vue-next';

interface EditableProduct {
    id: number;
    sku: string;
    name: string;
    description: string | null;
    category_id: number | null;
    unit_id: number;
    sale_price: string;
    wholesale_price: string | null;
    is_inventoried: boolean;
    min_stock: string;
    weight_kg: string | null;
}

const props = defineProps<{
    product: EditableProduct | null;
    categories: { id: number; name: string }[];
    units: { id: number; code: string; name: string }[];
}>();

const isEdit = props.product !== null;
const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Productos', href: '/productos' },
    { title: isEdit ? 'Editar' : 'Nuevo', href: '#' },
];

const form = useForm({
    sku: props.product?.sku ?? '',
    name: props.product?.name ?? '',
    description: props.product?.description ?? '',
    category_id: props.product?.category_id ? String(props.product.category_id) : '',
    unit_id: props.product?.unit_id ? String(props.product.unit_id) : String(props.units[0]?.id ?? ''),
    sale_price: props.product?.sale_price ?? '0.00',
    wholesale_price: props.product?.wholesale_price ?? '',
    is_inventoried: props.product?.is_inventoried ?? true,
    min_stock: props.product?.min_stock ?? '0',
    weight_kg: props.product?.weight_kg ?? '',
});

const submit = () => {
    const data = form.transform((d) => ({ ...d, category_id: d.category_id === '' ? null : d.category_id, wholesale_price: d.wholesale_price === '' ? null : d.wholesale_price, weight_kg: d.weight_kg === '' ? null : d.weight_kg }));
    if (props.product) {
        data.put(route('products.update', { product: props.product.id }), { preserveScroll: true });
    } else {
        data.post(route('products.store'), { preserveScroll: true });
    }
};
</script>

<template>
    <Head :title="isEdit ? 'Editar producto' : 'Nuevo producto'" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageHeader
            :title="isEdit ? 'Editar producto' : 'Nuevo producto'"
            description="Datos del producto, precios y control de stock."
        />

        <form class="max-w-3xl" @submit.prevent="submit">
            <Card>
                <CardContent class="grid gap-5 pt-6">
                    <div class="grid gap-5 sm:grid-cols-3">
                        <div class="grid gap-2">
                            <Label for="sku">Código</Label>
                            <Input id="sku" v-model="form.sku" required autocomplete="off" class="uppercase" />
                            <InputError :message="form.errors.sku" />
                        </div>
                        <div class="grid gap-2 sm:col-span-2">
                            <Label for="name">Nombre</Label>
                            <Input id="name" v-model="form.name" required autocomplete="off" />
                            <InputError :message="form.errors.name" />
                        </div>
                    </div>

                    <div class="grid gap-5 sm:grid-cols-3">
                        <div class="grid gap-2">
                            <Label for="category_id">Categoría (opcional)</Label>
                            <NativeSelect id="category_id" v-model="form.category_id">
                                <option value="">Sin categoría</option>
                                <option v-for="c in categories" :key="c.id" :value="String(c.id)">{{ c.name }}</option>
                            </NativeSelect>
                            <InputError :message="form.errors.category_id" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="unit_id">Unidad de medida</Label>
                            <NativeSelect id="unit_id" v-model="form.unit_id">
                                <option v-for="u in units" :key="u.id" :value="String(u.id)">{{ u.code }} — {{ u.name }}</option>
                            </NativeSelect>
                            <InputError :message="form.errors.unit_id" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="sale_price">Precio de venta (S/)</Label>
                            <Input id="sale_price" v-model="form.sale_price" type="number" step="0.01" min="0" inputmode="decimal" required />
                            <InputError :message="form.errors.sale_price" />
                        </div>
                    </div>

                    <div class="grid items-start gap-5 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="weight_kg">Peso por unidad (kg, opcional)</Label>
                        <Input id="weight_kg" v-model="form.weight_kg" type="number" step="0.001" min="0" inputmode="decimal" placeholder="Ej. 10 para un balón de 10 kg" />
                        <p class="text-xs text-muted-foreground">Se usa para calcular los kilos de cada venta y comprobante.</p>
                        <InputError :message="form.errors.weight_kg" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="wholesale_price">Precio mayorista (S/, opcional)</Label>
                        <Input id="wholesale_price" v-model="form.wholesale_price" type="number" step="0.01" min="0" inputmode="decimal" />
                        <InputError :message="form.errors.wholesale_price" />
                    </div>
                    </div>

                    <div class="grid gap-2">
                        <Label for="description">Descripción (opcional)</Label>
                        <Textarea id="description" v-model="form.description" rows="3" />
                        <InputError :message="form.errors.description" />
                    </div>

                    <div class="grid gap-3 rounded-md border p-4">
                        <Label for="is_inventoried" class="flex cursor-pointer items-center gap-3 font-normal">
                            <Checkbox
                                id="is_inventoried"
                                :model-value="form.is_inventoried"
                                @update:model-value="form.is_inventoried = $event === true"
                            />
                            Controlar existencias de este producto
                        </Label>
                        <p class="text-xs text-muted-foreground">Desmárcalo solo para servicios u otros ítems sin stock.</p>
                        <InputError :message="form.errors.is_inventoried" />

                        <div v-if="form.is_inventoried" class="grid gap-2 sm:max-w-xs">
                            <Label for="min_stock">Stock mínimo (alerta)</Label>
                            <Input id="min_stock" v-model="form.min_stock" type="number" step="0.001" min="0" inputmode="decimal" />
                            <InputError :message="form.errors.min_stock" />
                        </div>
                    </div>

                    <div class="flex items-center gap-3">
                        <Button type="submit" :disabled="form.processing">
                            <LoaderCircle v-if="form.processing" class="animate-spin" />
                            {{ isEdit ? 'Guardar cambios' : 'Crear producto' }}
                        </Button>
                        <Button variant="outline" as-child>
                            <Link :href="route('products.index')">Cancelar</Link>
                        </Button>
                    </div>
                </CardContent>
            </Card>
        </form>
    </AppLayout>
</template>
