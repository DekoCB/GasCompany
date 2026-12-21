<script setup lang="ts">
import { NativeSelect } from '@/components/ui/native-select';
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/PageHeader.vue';
import PartyFields from '@/components/PartyFields.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem, SelectOption } from '@/types';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { LoaderCircle } from 'lucide-vue-next';

interface EditableCustomer {
    id: number;
    document_type: string;
    document_number: string;
    name: string;
    trade_name: string | null;
    address: string | null;
    phone: string | null;
    email: string | null;
    contact_name: string | null;
    credit_limit: string;
    price_tier: string;
    notes: string | null;
}

const props = defineProps<{ customer: EditableCustomer | null; documentTypes: SelectOption[] }>();

const isEdit = props.customer !== null;
const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Clientes', href: '/clientes' },
    { title: isEdit ? 'Editar' : 'Nuevo', href: '#' },
];

const form = useForm({
    document_type: props.customer?.document_type ?? 'dni',
    document_number: props.customer?.document_number ?? '',
    name: props.customer?.name ?? '',
    trade_name: props.customer?.trade_name ?? '',
    address: props.customer?.address ?? '',
    phone: props.customer?.phone ?? '',
    email: props.customer?.email ?? '',
    contact_name: props.customer?.contact_name ?? '',
    credit_limit: props.customer?.credit_limit ?? '0.00',
    price_tier: props.customer?.price_tier ?? 'retail',
    notes: props.customer?.notes ?? '',
});

const submit = () => {
    if (props.customer) {
        form.put(route('customers.update', { customer: props.customer.id }), { preserveScroll: true });
    } else {
        form.post(route('customers.store'), { preserveScroll: true });
    }
};
</script>

<template>
    <Head :title="isEdit ? 'Editar cliente' : 'Nuevo cliente'" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageHeader
            :title="isEdit ? 'Editar cliente' : 'Nuevo cliente'"
            description="Datos del cliente, límite de crédito y lista de precios."
        />

        <form class="max-w-3xl" @submit.prevent="submit">
            <Card>
                <CardContent class="grid gap-5 pt-6">
                    <PartyFields v-model:form="form" :document-types="documentTypes" />

                    <div class="grid gap-2 sm:max-w-xs">
                        <Label for="credit_limit">Límite de crédito (S/)</Label>
                        <Input id="credit_limit" v-model="form.credit_limit" type="number" step="0.01" min="0" inputmode="decimal" />
                        <InputError :message="form.errors.credit_limit" />
                    </div>

                    <div class="grid gap-2 sm:max-w-xs">
                        <Label for="price_tier">Lista de precios</Label>
                        <NativeSelect id="price_tier" v-model="form.price_tier">
                            <option value="retail">Precio público</option>
                            <option value="wholesale">Precio mayorista</option>
                        </NativeSelect>
                        <InputError :message="form.errors.price_tier" />
                    </div>

                    <div class="flex items-center gap-3">
                        <Button type="submit" :disabled="form.processing">
                            <LoaderCircle v-if="form.processing" class="animate-spin" />
                            {{ isEdit ? 'Guardar cambios' : 'Crear cliente' }}
                        </Button>
                        <Button variant="outline" as-child>
                            <Link :href="route('customers.index')">Cancelar</Link>
                        </Button>
                    </div>
                </CardContent>
            </Card>
        </form>
    </AppLayout>
</template>
