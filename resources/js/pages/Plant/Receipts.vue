<script setup lang="ts">
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/PageHeader.vue';
import PlantTabs from '@/components/PlantTabs.vue';
import StatCard from '@/components/StatCard.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { Table, TableBody, TableCell, TableEmpty, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { usePermissions } from '@/composables/usePermissions';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDate, formatMoney, formatQuantity } from '@/lib/format';
import type { BreadcrumbItem } from '@/types';
import { Head, useForm } from '@inertiajs/vue3';
import { Ban } from 'lucide-vue-next';
import { ref } from 'vue';

type Receipt = {
    id: number; date: string; supplier: string | null; guide_number: string | null; plate: string | null; kilos_bought: string;
    kilos_loaded: string; price_per_ton: string | null; amount: string; status: string; annul_reason: string | null;
};
defineProps<{ receipts: Receipt[]; suppliers: { id: number; name: string }[]; stock: string }>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Planta GLP', href: '/planta/reporte-diario' }, { title: 'Compras de GLP', href: '#' }];
const { can } = usePermissions();
const today = new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10);

const form = useForm({ receipt_date: today, supplier_id: '', guide_number: '', plate: '', kilos_bought: '', kilos_loaded: '', price_per_ton: '', notes: '' });
const submit = () => form.post(route('plant.receipts.store'), { preserveScroll: true, onSuccess: () => form.reset('guide_number', 'plate', 'kilos_bought', 'kilos_loaded', 'price_per_ton', 'notes') });

const target = ref<Receipt | null>(null);
const annulForm = useForm({ reason: '' });
const annul = () => {
    if (!target.value) return;
    annulForm.post(route('plant.receipts.annul', { receipt: target.value.id }), {
        preserveScroll: true,
        onSuccess: () => {
            target.value = null;
            annulForm.reset();
        },
    });
};
</script>

<template>
    <Head title="Compras de GLP" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageHeader title="Compras de GLP" description="Ingreso de GLP a los tanques. La existencia se calcula con las compras, lo vendido y la merma." />
        <PlantTabs current="receipts" />

        <div class="grid gap-4 sm:grid-cols-2">
            <StatCard label="Existencia calculada de GLP (kg)" :value="formatQuantity(Number(stock))" />
            <StatCard label="Compras registradas" :value="receipts.filter((r) => r.status === 'active').length" />
        </div>

        <Card v-if="can('plant.create')">
            <CardContent class="pt-6">
                <form class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4" @submit.prevent="submit">
                    <div class="grid gap-2"><Label for="g-date">Fecha</Label><Input id="g-date" v-model="form.receipt_date" type="date" :max="today" required /><InputError :message="form.errors.receipt_date" /></div>
                    <div class="grid gap-2 lg:col-span-2">
                        <Label for="g-sup">Proveedor</Label>
                        <NativeSelect id="g-sup" v-model="form.supplier_id">
                            <option value="">Sin proveedor</option>
                            <option v-for="s in suppliers" :key="s.id" :value="String(s.id)">{{ s.name }}</option>
                        </NativeSelect>
                        <InputError :message="form.errors.supplier_id" />
                    </div>
                    <div class="grid gap-2"><Label for="g-guide">Guía / N.º de pedido</Label><Input id="g-guide" v-model="form.guide_number" autocomplete="off" /></div>
                    <div class="grid gap-2"><Label for="g-plate">Placa cisterna</Label><Input id="g-plate" v-model="form.plate" class="font-mono uppercase" /></div>
                    <div class="grid gap-2"><Label for="g-bought">Kilos comprados</Label><Input id="g-bought" v-model="form.kilos_bought" type="number" step="0.001" min="0" /><InputError :message="form.errors.kilos_bought" /></div>
                    <div class="grid gap-2"><Label for="g-loaded">Kilos cargados (recibidos)</Label><Input id="g-loaded" v-model="form.kilos_loaded" type="number" step="0.001" min="0" required /><InputError :message="form.errors.kilos_loaded" /></div>
                    <div class="grid gap-2"><Label for="g-price">Precio por tonelada (S/)</Label><Input id="g-price" v-model="form.price_per_ton" type="number" step="0.01" min="0" /><InputError :message="form.errors.price_per_ton" /></div>
                    <div class="grid gap-2 lg:col-span-3"><Label for="g-notes">Observaciones</Label><Input id="g-notes" v-model="form.notes" autocomplete="off" /></div>
                    <div class="flex items-end"><Button type="submit" :disabled="form.processing">Registrar compra</Button></div>
                </form>
            </CardContent>
        </Card>

        <Card>
            <Table>
                <TableHeader>
                    <TableRow class="hover:bg-transparent">
                        <TableHead>Fecha</TableHead><TableHead>Proveedor</TableHead><TableHead>Guía</TableHead><TableHead>Placa</TableHead>
                        <TableHead class="text-right">Comprados kg</TableHead><TableHead class="text-right">Cargados kg</TableHead><TableHead class="text-right">S/ por TN</TableHead>
                        <TableHead class="text-right">Importe</TableHead><TableHead>Estado</TableHead><TableHead class="text-right">Acciones</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableEmpty v-if="receipts.length === 0" :colspan="10" />
                    <TableRow v-for="r in receipts" :key="r.id" :class="r.status === 'annulled' ? 'opacity-50' : ''">
                        <TableCell class="tabular">{{ formatDate(r.date) }}</TableCell>
                        <TableCell>{{ r.supplier }}</TableCell>
                        <TableCell class="tabular">{{ r.guide_number }}</TableCell>
                        <TableCell class="font-mono text-xs">{{ r.plate }}</TableCell>
                        <TableCell class="tabular text-right">{{ formatQuantity(Number(r.kilos_bought)) }}</TableCell>
                        <TableCell class="tabular text-right font-medium">{{ formatQuantity(Number(r.kilos_loaded)) }}</TableCell>
                        <TableCell class="tabular text-right">{{ r.price_per_ton ? formatMoney(r.price_per_ton) : '' }}</TableCell>
                        <TableCell class="tabular text-right">{{ Number(r.amount) > 0 ? formatMoney(r.amount) : '' }}</TableCell>
                        <TableCell><Badge :variant="r.status === 'annulled' ? 'destructive' : 'success'">{{ r.status === 'annulled' ? 'Anulada' : 'Vigente' }}</Badge></TableCell>
                        <TableCell>
                            <div class="flex justify-end">
                                <Button v-if="r.status === 'active' && can('plant.annul')" variant="ghost" size="icon" title="Anular compra" @click="target = r"><Ban class="text-destructive" /></Button>
                            </div>
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </Card>

        <ConfirmDialog
            :open="target !== null"
            title="Anular compra de GLP"
            description="Los kilos dejarán de sumar a la existencia de GLP."
            confirm-label="Anular compra"
            destructive
            :processing="annulForm.processing"
            @update:open="(o: boolean) => { if (!o) { target = null; annulForm.reset(); annulForm.clearErrors(); } }"
            @confirm="annul"
        >
            <div class="grid gap-2">
                <Label for="g-reason">Motivo</Label>
                <Input id="g-reason" v-model="annulForm.reason" autocomplete="off" />
                <InputError :message="annulForm.errors.reason" />
            </div>
        </ConfirmDialog>
    </AppLayout>
</template>
