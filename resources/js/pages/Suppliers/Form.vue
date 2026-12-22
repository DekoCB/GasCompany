<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import PartyFields from '@/components/PartyFields.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem, SelectOption } from '@/types';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { LoaderCircle } from 'lucide-vue-next';

interface EditableSupplier {
    id: number;
    document_type: string;
    document_number: string;
    name: string;
    trade_name: string | null;
    address: string | null;
    phone: string | null;
    email: string | null;
    contact_name: string | null;
    notes: string | null;
}

const props = defineProps<{ supplier: EditableSupplier | null; documentTypes: SelectOption[] }>();

const isEdit = props.supplier !== null;
const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Proveedores', href: '/proveedores' },
    { title: isEdit ? 'Editar' : 'Nuevo', href: '#' },
];

const form = useForm({
    document_type: props.supplier?.document_type ?? 'ruc',
    document_number: props.supplier?.document_number ?? '',
    name: props.supplier?.name ?? '',
    trade_name: props.supplier?.trade_name ?? '',
    address: props.supplier?.address ?? '',
    phone: props.supplier?.phone ?? '',
    email: props.supplier?.email ?? '',
    contact_name: props.supplier?.contact_name ?? '',
    notes: props.supplier?.notes ?? '',
});

const submit = () => {
    if (props.supplier) {
        form.put(route('suppliers.update', { supplier: props.supplier.id }), { preserveScroll: true });
    } else {
        form.post(route('suppliers.store'), { preserveScroll: true });
    }
};
</script>

<template>
    <Head :title="isEdit ? 'Editar proveedor' : 'Nuevo proveedor'" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageHeader :title="isEdit ? 'Editar proveedor' : 'Nuevo proveedor'" description="Datos del proveedor para registrar compras." />

        <form class="max-w-3xl" @submit.prevent="submit">
            <Card>
                <CardContent class="grid gap-5 pt-6">
                    <PartyFields v-model:form="form" :document-types="documentTypes" :auto-lookup="!isEdit" />

                    <div class="flex items-center gap-3">
                        <Button type="submit" :disabled="form.processing">
                            <LoaderCircle v-if="form.processing" class="animate-spin" />
                            {{ isEdit ? 'Guardar cambios' : 'Crear proveedor' }}
                        </Button>
                        <Button variant="outline" as-child>
                            <Link :href="route('suppliers.index')">Cancelar</Link>
                        </Button>
                    </div>
                </CardContent>
            </Card>
        </form>
    </AppLayout>
</template>
