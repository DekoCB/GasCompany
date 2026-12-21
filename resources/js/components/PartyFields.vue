<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { Textarea } from '@/components/ui/textarea';
import type { SelectOption } from '@/types';

/** Campos comunes de clientes y proveedores (documento de identidad y contacto). */
export interface PartyFormData {
    document_type: string;
    document_number: string;
    name: string;
    trade_name: string;
    address: string;
    phone: string;
    email: string;
    contact_name: string;
    notes: string;
}

defineProps<{
    documentTypes: SelectOption[];
    nameLabel?: string;
}>();

// El formulario es del padre (useForm); se recibe como modelo para editarlo sin mutar props.
const form = defineModel<PartyFormData & { errors: Partial<Record<keyof PartyFormData, string>> }>('form', { required: true });
</script>

<template>
    <div class="grid gap-5 sm:grid-cols-3">
        <div class="grid gap-2">
            <Label for="document_type">Tipo de documento</Label>
            <NativeSelect id="document_type" v-model="form.document_type">
                <option v-for="t in documentTypes" :key="t.value" :value="t.value">{{ t.label }}</option>
            </NativeSelect>
            <InputError :message="form.errors.document_type" />
        </div>
        <div class="grid gap-2 sm:col-span-2">
            <Label for="document_number">Número de documento</Label>
            <Input id="document_number" v-model="form.document_number" required autocomplete="off" inputmode="text" />
            <InputError :message="form.errors.document_number" />
        </div>
    </div>

    <div class="grid gap-5 sm:grid-cols-2">
        <div class="grid gap-2">
            <Label for="name">{{ nameLabel ?? 'Nombre o razón social' }}</Label>
            <Input id="name" v-model="form.name" required autocomplete="off" />
            <InputError :message="form.errors.name" />
        </div>
        <div class="grid gap-2">
            <Label for="trade_name">Nombre comercial (opcional)</Label>
            <Input id="trade_name" v-model="form.trade_name" autocomplete="off" />
            <InputError :message="form.errors.trade_name" />
        </div>
    </div>

    <div class="grid gap-2">
        <Label for="address">Dirección (opcional)</Label>
        <Input id="address" v-model="form.address" autocomplete="off" />
        <InputError :message="form.errors.address" />
    </div>

    <div class="grid gap-5 sm:grid-cols-3">
        <div class="grid gap-2">
            <Label for="contact_name">Contacto (opcional)</Label>
            <Input id="contact_name" v-model="form.contact_name" autocomplete="off" />
            <InputError :message="form.errors.contact_name" />
        </div>
        <div class="grid gap-2">
            <Label for="phone">Teléfono (opcional)</Label>
            <Input id="phone" v-model="form.phone" autocomplete="off" inputmode="tel" />
            <InputError :message="form.errors.phone" />
        </div>
        <div class="grid gap-2">
            <Label for="email">Correo (opcional)</Label>
            <Input id="email" v-model="form.email" type="email" autocomplete="off" />
            <InputError :message="form.errors.email" />
        </div>
    </div>

    <div class="grid gap-2">
        <Label for="notes">Observaciones (opcional)</Label>
        <Textarea id="notes" v-model="form.notes" rows="3" />
        <InputError :message="form.errors.notes" />
    </div>
</template>
