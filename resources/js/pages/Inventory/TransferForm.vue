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
    { title: 'Transferencia', href: '#' },
];

const form = useForm({
    from_warehouse_id: String(props.warehouses[0]?.id ?? ''),
    to_warehouse_id: String(props.warehouses[1]?.id ?? ''),
    product_id: '',
    quantity: '',
    notes: '',
});

const submit = () => form.post(route('inventory.transfers.store'));
</script>

<template>
    <Head title="Transferencia entre almacenes" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageHeader
            title="Transferencia entre almacenes"
            description="Mueve stock de un almacén a otro. La salida y el ingreso se registran juntos o no se registra nada."
        />

        <form class="max-w-2xl" @submit.prevent="submit">
            <Card>
                <CardContent class="grid gap-5 pt-6">
                    <div class="grid gap-5 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="from_warehouse_id">Almacén de origen</Label>
                            <NativeSelect id="from_warehouse_id" v-model="form.from_warehouse_id">
                                <option v-for="w in warehouses" :key="w.id" :value="String(w.id)">{{ w.name }}</option>
                            </NativeSelect>
                            <InputError :message="form.errors.from_warehouse_id" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="to_warehouse_id">Almacén de destino</Label>
                            <NativeSelect id="to_warehouse_id" v-model="form.to_warehouse_id">
                                <option v-for="w in warehouses" :key="w.id" :value="String(w.id)">{{ w.name }}</option>
                            </NativeSelect>
                            <InputError :message="form.errors.to_warehouse_id" />
                        </div>
                    </div>

                    <div class="grid gap-5 sm:grid-cols-3">
                        <div class="grid gap-2 sm:col-span-2">
                            <Label for="product_id">Producto</Label>
                            <NativeSelect id="product_id" v-model="form.product_id">
                                <option value="" disabled>Selecciona un producto</option>
                                <option v-for="p in products" :key="p.id" :value="String(p.id)">{{ p.label }}</option>
                            </NativeSelect>
                            <InputError :message="form.errors.product_id" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="quantity">Cantidad</Label>
                            <Input id="quantity" v-model="form.quantity" type="number" step="0.001" min="0.001" inputmode="decimal" required />
                            <InputError :message="form.errors.quantity" />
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
                            Transferir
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
