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
import type { BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { LoaderCircle } from 'lucide-vue-next';

const props = defineProps<{
    warehouses: { id: number; name: string }[];
    products: { id: number; label: string }[];
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Inventarios', href: '/inventario' },
    { title: 'Ajuste de stock', href: '#' },
];

const form = useForm({
    warehouse_id: String(props.warehouses[0]?.id ?? ''),
    product_id: '',
    direction: 'in',
    quantity: '',
    unit_cost: '',
    notes: '',
});

const submit = () =>
    form
        .transform((d) => ({ ...d, unit_cost: d.direction === 'in' && d.unit_cost !== '' ? d.unit_cost : null }))
        .post(route('inventory.adjustments.store'));
</script>

<template>
    <Head title="Ajuste de stock" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageHeader
            title="Ajuste de stock"
            description="Corrige existencias por conteo, merma o ingreso inicial. El motivo es obligatorio y queda auditado."
        />

        <form class="max-w-2xl" @submit.prevent="submit">
            <Card>
                <CardContent class="grid gap-5 pt-6">
                    <div class="grid gap-5 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="warehouse_id">Almacén</Label>
                            <NativeSelect id="warehouse_id" v-model="form.warehouse_id">
                                <option v-for="w in warehouses" :key="w.id" :value="String(w.id)">{{ w.name }}</option>
                            </NativeSelect>
                            <InputError :message="form.errors.warehouse_id" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="direction">Tipo de ajuste</Label>
                            <NativeSelect id="direction" v-model="form.direction">
                                <option value="in">Ingreso (aumenta el stock)</option>
                                <option value="out">Salida (disminuye el stock)</option>
                            </NativeSelect>
                            <InputError :message="form.errors.direction" />
                        </div>
                    </div>

                    <div class="grid gap-2">
                        <Label for="product_id">Producto</Label>
                        <NativeSelect id="product_id" v-model="form.product_id">
                            <option value="" disabled>Selecciona un producto</option>
                            <option v-for="p in products" :key="p.id" :value="String(p.id)">{{ p.label }}</option>
                        </NativeSelect>
                        <InputError :message="form.errors.product_id" />
                    </div>

                    <div class="grid gap-5 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="quantity">Cantidad</Label>
                            <Input id="quantity" v-model="form.quantity" type="number" step="0.001" min="0.001" inputmode="decimal" required />
                            <InputError :message="form.errors.quantity" />
                        </div>
                        <div v-if="form.direction === 'in'" class="grid gap-2">
                            <Label for="unit_cost">Costo unitario (opcional)</Label>
                            <Input id="unit_cost" v-model="form.unit_cost" type="number" step="0.0001" min="0" inputmode="decimal" />
                            <InputError :message="form.errors.unit_cost" />
                        </div>
                    </div>

                    <div class="grid gap-2">
                        <Label for="notes">Motivo</Label>
                        <Textarea id="notes" v-model="form.notes" rows="3" required />
                        <InputError :message="form.errors.notes" />
                    </div>

                    <div class="flex items-center gap-3">
                        <Button type="submit" :disabled="form.processing">
                            <LoaderCircle v-if="form.processing" class="animate-spin" />
                            Registrar ajuste
                        </Button>
                        <Button variant="outline" as-child>
                            <Link :href="route('inventory.stock')">Cancelar</Link>
                        </Button>
                    </div>
                </CardContent>
            </Card>
        </form>
    </AppLayout>
</template>
