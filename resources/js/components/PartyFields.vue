<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { Textarea } from '@/components/ui/textarea';
import { Button } from '@/components/ui/button';
import type { SelectOption } from '@/types';
import { Link } from '@inertiajs/vue3';
import { CircleAlert, CircleCheck, Info, LoaderCircle, Search } from 'lucide-vue-next';
import { ref, watch } from 'vue';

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

const props = withDefaults(
    defineProps<{
        documentTypes: SelectOption[];
        nameLabel?: string;
        /** Búsqueda automática al completar un DNI (8) o RUC (11) en altas nuevas. */
        autoLookup?: boolean;
    }>(),
    { autoLookup: false },
);

// El formulario es del padre (useForm); se recibe como modelo para editarlo sin mutar props.
const form = defineModel<PartyFormData & { errors: Partial<Record<keyof PartyFormData, string>> }>('form', { required: true });

interface LookupResult {
    ok: boolean;
    code: string;
    message: string;
    existing: { kind: string; id: number; name: string; url: string } | null;
    data: { name: string; trade_name: string | null; address: string | null; status: string | null } | null;
}

const searching = ref(false);
const result = ref<LookupResult | null>(null);
let lastQuery = '';

const canSearch = () => (form.value.document_type === 'dni' && /^\d{8}$/.test(form.value.document_number)) || (form.value.document_type === 'ruc' && /^\d{11}$/.test(form.value.document_number));

async function search(manual = true) {
    if (!canSearch() || searching.value) return;
    const key = `${form.value.document_type}:${form.value.document_number}`;
    if (!manual && key === lastQuery) return;
    lastQuery = key;
    searching.value = true;
    try {
        const url = route('documents.lookup', { type: form.value.document_type, number: form.value.document_number });
        const res = await fetch(url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
        result.value = res.ok ? ((await res.json()) as LookupResult) : { ok: false, code: 'error', message: 'No se pudo realizar la consulta.', existing: null, data: null };
        const d = result.value.data;
        if (d && (manual || !form.value.name)) {
            form.value.name = d.name;
            if (d.trade_name && (manual || !form.value.trade_name)) form.value.trade_name = d.trade_name;
            if (d.address && (manual || !form.value.address)) form.value.address = d.address;
        }
    } catch {
        result.value = { ok: false, code: 'error', message: 'No se pudo realizar la consulta.', existing: null, data: null };
    } finally {
        searching.value = false;
    }
}

// Al escribir el número: el tipo se deduce por la longitud y, en altas, se busca solo.
watch(
    () => form.value.document_number,
    (n) => {
        result.value = null;
        if (!props.autoLookup) return;
        if (/^\d{8}$/.test(n)) form.value.document_type = 'dni';
        else if (/^\d{11}$/.test(n)) form.value.document_type = 'ruc';
        if (canSearch()) search(false);
    },
);
</script>

<template>
    <h3 class="flex items-center gap-3 text-[11px] font-semibold tracking-[0.16em] text-muted-foreground uppercase after:h-px after:flex-1 after:bg-border">Identificación</h3>
    <div class="grid items-start gap-5 sm:grid-cols-3">
        <div class="grid gap-2">
            <Label for="document_type">Tipo de documento</Label>
            <NativeSelect id="document_type" v-model="form.document_type">
                <option v-for="t in documentTypes" :key="t.value" :value="t.value">{{ t.label }}</option>
            </NativeSelect>
            <InputError :message="form.errors.document_type" />
        </div>
        <div class="grid gap-2 sm:col-span-2">
            <Label for="document_number">Número de documento</Label>
            <div class="flex gap-2">
                <Input id="document_number" v-model="form.document_number" required autocomplete="off" inputmode="text" placeholder="DNI (8) o RUC (11)" @keydown.enter.prevent="search(true)" />
                <Button v-if="form.document_type === 'dni' || form.document_type === 'ruc'" type="button" variant="secondary" class="shrink-0" :disabled="!canSearch() || searching" @click="search(true)">
                    <LoaderCircle v-if="searching" class="animate-spin" />
                    <Search v-else />
                    Buscar
                </Button>
            </div>
            <InputError :message="form.errors.document_number" />
            <div v-if="result" class="flex items-start gap-2 rounded-lg border px-3 py-2 text-sm" :class="result.ok ? 'border-success/30 bg-success/10 text-success' : result.existing ? 'border-warning/40 bg-warning/10 text-warning' : 'bg-muted/50 text-muted-foreground'" role="status">
                <CircleCheck v-if="result.ok" class="mt-0.5 size-4 shrink-0" />
                <CircleAlert v-else-if="result.existing" class="mt-0.5 size-4 shrink-0" />
                <Info v-else class="mt-0.5 size-4 shrink-0" />
                <div class="min-w-0 flex-1 space-y-0.5">
                    <p>
                        {{ result.message }}
                        <span v-if="result.data?.status" class="font-medium">Estado SUNAT: {{ result.data.status }}.</span>
                    </p>
                    <p v-if="result.existing">
                        Ya está registrado como {{ result.existing.kind }}:
                        <Link :href="result.existing.url" class="font-medium underline underline-offset-2">{{ result.existing.name }}</Link>
                    </p>
                </div>
            </div>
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

    <h3 class="flex items-center gap-3 text-[11px] font-semibold tracking-[0.16em] text-muted-foreground uppercase after:h-px after:flex-1 after:bg-border">Contacto</h3>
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

    <h3 class="flex items-center gap-3 text-[11px] font-semibold tracking-[0.16em] text-muted-foreground uppercase after:h-px after:flex-1 after:bg-border">Notas</h3>
    <div class="grid gap-2">
        <Label for="notes">Observaciones (opcional)</Label>
        <Textarea id="notes" v-model="form.notes" rows="3" />
        <InputError :message="form.errors.notes" />
    </div>
</template>
