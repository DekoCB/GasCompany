<script setup lang="ts">
import ExportMenu from '@/components/ExportMenu.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/PageHeader.vue';
import SortableHead from '@/components/SortableHead.vue';
import TablePagination from '@/components/TablePagination.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { Table, TableBody, TableCell, TableEmpty, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { usePermissions } from '@/composables/usePermissions';
import { useServerTable } from '@/composables/useServerTable';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDate, formatMoney } from '@/lib/format';
import type { BreadcrumbItem, Paginated, TableFilters } from '@/types';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Ban, Plus, Printer, Search } from 'lucide-vue-next';
import { ref } from 'vue';

interface CollectionRow {
    id: number;
    number: string;
    date: string;
    customer: string;
    sale: string;
    amount: string;
    method: string;
    reference: string | null;
    split: string;
    status: 'active' | 'annulled';
}

const props = defineProps<{
    collections: Paginated<CollectionRow>;
    filters: TableFilters & { status: string };
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Cobranzas', href: '/cobranzas' }];

const { can } = usePermissions();
const { state, sortBy, setFilter, goToPage } = useServerTable(() => route('collections.index'), { ...props.filters });

const target = ref<CollectionRow | null>(null);
const form = useForm({ reason: '' });
const annul = () => {
    if (!target.value) return;
    form.post(route('collections.annul', { collection: target.value.id }), {
        preserveScroll: true,
        onSuccess: () => {
            target.value = null;
            form.reset();
        },
    });
};
const close = (open: boolean) => {
    if (!open) {
        target.value = null;
        form.reset();
        form.clearErrors();
    }
};
</script>

<template>
    <Head title="Cobranzas" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageHeader title="Cobranzas" description="Pagos recibidos de ventas a crédito. Se aplican a las cuotas más antiguas primero.">
            <template #actions>
                <ExportMenu list="cobranzas" permission="collections.export" />
                <Button v-if="can('collections.create')" as-child>
                    <Link :href="route('collections.create')"><Plus /> Nueva cobranza</Link>
                </Button>
            </template>
        </PageHeader>

        <Card>
            <div class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center">
                <div class="relative flex-1">
                    <Search class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                    <Input
                        v-model="state.search"
                        class="pl-9"
                        placeholder="Buscar por cobranza, venta, cliente o referencia"
                        aria-label="Buscar cobranzas"
                    />
                </div>
                <NativeSelect :model-value="state.status" class="sm:w-44" aria-label="Estado" @update:model-value="setFilter('status', $event)">
                    <option value="">Todas</option>
                    <option value="active">Vigentes</option>
                    <option value="annulled">Anuladas</option>
                </NativeSelect>
            </div>

            <Table>
                <TableHeader>
                    <TableRow class="hover:bg-transparent">
                        <SortableHead column="collections.id" :sort="state.sort" :direction="state.direction" @sort="sortBy">Número</SortableHead>
                        <SortableHead column="collections.collection_date" :sort="state.sort" :direction="state.direction" @sort="sortBy"
                            >Fecha</SortableHead
                        >
                        <SortableHead column="customers.name" :sort="state.sort" :direction="state.direction" @sort="sortBy">Cliente</SortableHead>
                        <TableHead>Venta</TableHead>
                        <TableHead>Medio</TableHead>
                        <SortableHead column="collections.amount" :sort="state.sort" :direction="state.direction" class="text-right" @sort="sortBy"
                            >Monto</SortableHead
                        >
                        <TableHead>Estado</TableHead>
                        <TableHead class="text-right">Acciones</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableEmpty v-if="collections.data.length === 0" :colspan="8" />
                    <TableRow v-for="c in collections.data" :key="c.id">
                        <TableCell class="tabular font-medium">{{ c.number }}</TableCell>
                        <TableCell class="tabular text-muted-foreground">{{ formatDate(c.date) }}</TableCell>
                        <TableCell>{{ c.customer }}</TableCell>
                        <TableCell class="tabular">{{ c.sale }}</TableCell>
                        <TableCell class="text-muted-foreground">
                            {{ c.method }}
                            <span v-if="c.method === 'Mixto' && c.split" class="block text-xs">{{ c.split }}</span>
                            <span v-if="c.reference" class="block text-xs">{{ c.reference }}</span>
                        </TableCell>
                        <TableCell class="tabular text-right font-medium">{{ formatMoney(c.amount) }}</TableCell>
                        <TableCell
                            ><Badge :variant="c.status === 'annulled' ? 'destructive' : 'success'">{{
                                c.status === 'annulled' ? 'Anulada' : 'Vigente'
                            }}</Badge></TableCell
                        >
                        <TableCell>
                            <div class="flex justify-end">
                                <Button variant="ghost" size="icon" as-child title="Imprimir recibo">
                                    <a :href="route('collections.pdf', { collection: c.id })" target="_blank" :aria-label="`Imprimir recibo ${c.number}`"><Printer /></a>
                                </Button>
                                <Button
                                    v-if="c.status === 'active' && can('collections.annul')"
                                    variant="ghost"
                                    size="icon"
                                    title="Anular cobranza"
                                    :aria-label="`Anular cobranza ${c.number}`"
                                    @click="target = c"
                                >
                                    <Ban class="text-destructive" />
                                </Button>
                            </div>
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>

            <TablePagination :meta="collections" @page="goToPage" />
        </Card>

        <ConfirmDialog
            :open="target !== null"
            title="Anular cobranza"
            description="El monto cobrado volverá a quedar pendiente en las cuotas afectadas."
            confirm-label="Anular cobranza"
            destructive
            :processing="form.processing"
            @update:open="close"
            @confirm="annul"
        >
            <div class="grid gap-2">
                <Label for="annul-reason">Motivo de la anulación</Label>
                <Input id="annul-reason" v-model="form.reason" autocomplete="off" />
                <InputError :message="form.errors.reason" />
            </div>
        </ConfirmDialog>
    </AppLayout>
</template>
