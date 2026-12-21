<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/PageHeader.vue';
import SettingsTabs from '@/components/SettingsTabs.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { usePermissions } from '@/composables/usePermissions';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';
import { Head, useForm } from '@inertiajs/vue3';
import { LoaderCircle } from 'lucide-vue-next';

interface Company {
    ruc: string | null;
    legal_name: string;
    trade_name: string | null;
    fiscal_address: string | null;
    phone: string | null;
    email: string | null;
    website: string | null;
    currency: string;
}

const props = defineProps<{ company: Company }>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Configuración', href: '/configuracion/empresa' }];

const { can } = usePermissions();
const readOnly = !can('settings.configure');

const form = useForm({
    ruc: props.company.ruc ?? '',
    legal_name: props.company.legal_name,
    trade_name: props.company.trade_name ?? '',
    fiscal_address: props.company.fiscal_address ?? '',
    phone: props.company.phone ?? '',
    email: props.company.email ?? '',
    website: props.company.website ?? '',
    currency: props.company.currency,
});

const submit = () => form.put(route('company.update'), { preserveScroll: true });
</script>

<template>
    <Head title="Configuración · Empresa" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageHeader title="Configuración" description="Datos de la empresa que aparecerán en documentos y reportes." />
        <SettingsTabs />

        <form class="max-w-3xl" @submit.prevent="submit">
            <Card>
                <CardContent class="grid gap-5 pt-6">
                    <div class="grid gap-5 sm:grid-cols-3">
                        <div class="grid gap-2 sm:col-span-2">
                            <Label for="legal_name">Razón social</Label>
                            <Input id="legal_name" v-model="form.legal_name" required :disabled="readOnly" />
                            <InputError :message="form.errors.legal_name" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="ruc">RUC</Label>
                            <Input id="ruc" v-model="form.ruc" inputmode="numeric" maxlength="11" class="tabular" :disabled="readOnly" />
                            <InputError :message="form.errors.ruc" />
                        </div>
                    </div>

                    <div class="grid gap-2">
                        <Label for="trade_name">Nombre comercial</Label>
                        <Input id="trade_name" v-model="form.trade_name" :disabled="readOnly" />
                        <InputError :message="form.errors.trade_name" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="fiscal_address">Dirección fiscal</Label>
                        <Input id="fiscal_address" v-model="form.fiscal_address" :disabled="readOnly" />
                        <InputError :message="form.errors.fiscal_address" />
                    </div>

                    <div class="grid gap-5 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="phone">Teléfono</Label>
                            <Input id="phone" v-model="form.phone" :disabled="readOnly" />
                            <InputError :message="form.errors.phone" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="email">Correo electrónico</Label>
                            <Input id="email" v-model="form.email" type="email" :disabled="readOnly" />
                            <InputError :message="form.errors.email" />
                        </div>
                    </div>

                    <div class="grid gap-5 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="website">Sitio web</Label>
                            <Input id="website" v-model="form.website" :disabled="readOnly" />
                            <InputError :message="form.errors.website" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="currency">Moneda principal</Label>
                            <NativeSelect id="currency" v-model="form.currency" :disabled="readOnly">
                                <option value="PEN">Soles (PEN)</option>
                                <option value="USD">Dólares (USD)</option>
                            </NativeSelect>
                            <InputError :message="form.errors.currency" />
                        </div>
                    </div>

                    <div v-if="!readOnly">
                        <Button type="submit" :disabled="form.processing">
                            <LoaderCircle v-if="form.processing" class="animate-spin" />
                            Guardar cambios
                        </Button>
                    </div>
                </CardContent>
            </Card>
        </form>
    </AppLayout>
</template>
