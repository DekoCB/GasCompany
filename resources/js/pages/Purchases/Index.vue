<script setup lang="ts">
import ExportMenu from '@/components/ExportMenu.vue';
import PageHeader from '@/components/PageHeader.vue';
import PurchaseStatusBadge from '@/components/PurchaseStatusBadge.vue';
import SortableHead from '@/components/SortableHead.vue';
import TablePagination from '@/components/TablePagination.vue';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { Table, TableBody, TableCell, TableEmpty, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { usePermissions } from '@/composables/usePermissions';
import { useServerTable } from '@/composables/useServerTable';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDate, formatMoney } from '@/lib/format';
import type { BreadcrumbItem, Paginated, TableFilters } from '@/types';
import { Head, Link } from '@inertiajs/vue3';
import { Eye, Plus, Search } from 'lucide-vue-next';

interface PurchaseRow {
    id: number;
    number: string;
    date: string;
    supplier: string;
    supplier_document: string | null;
    status: string;
    total: string;
}

const props = defineProps<{
    purchases: Paginated<PurchaseRow>;
    filters: TableFilters & { status: string };
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Compras', href: '/compras' }];

const { can } = usePermissions();
const { state, sortBy, setFilter, goToPage } = useServerTable(() => route('purchases.index'), { ...props.filters });
</script>

<template>
    <Head title="Compras" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageHeader
            title="Compras"
            description="Una compra en borrador no afecta el stock; al confirmar la recepción, las existencias se actualizan."
        >
            <template #actions>
                <ExportMenu list="compras" permission="purchases.export" />
                <Button v-if="can('purchases.create')" as-child>
                    <Link :href="route('purchases.create')"><Plus /> Nueva compra</Link>
                </Button>
            </template>
        </PageHeader>

        <Card>
            <div class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center">
                <div class="relative flex-1">
                    <Search class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                    <Input v-model="state.search" class="pl-9" placeholder="Buscar por número, proveedor o comprobante" aria-label="Buscar compras" />
                </div>
                <NativeSelect :model-value="state.status" class="sm:w-48" aria-label="Estado" @update:model-value="setFilter('status', $event)">
                    <option value="">Todos los estados</option>
                    <option value="draft">Borrador</option>
                    <option value="received">Recibida</option>
                    <option value="annulled">Anulada</option>
                </NativeSelect>
            </div>

            <Table>
                <TableHeader>
                    <TableRow class="hover:bg-transparent">
                        <SortableHead column="purchases.id" :sort="state.sort" :direction="state.direction" @sort="sortBy">Número</SortableHead>
                        <SortableHead column="purchases.purchase_date" :sort="state.sort" :direction="state.direction" @sort="sortBy"
                            >Fecha</SortableHead
                        >
                        <SortableHead column="suppliers.name" :sort="state.sort" :direction="state.direction" @sort="sortBy">Proveedor</SortableHead>
                        <TableHead>Comprobante</TableHead>
                        <SortableHead column="purchases.total" :sort="state.sort" :direction="state.direction" class="text-right" @sort="sortBy"
                            >Total</SortableHead
                        >
                        <SortableHead column="purchases.status" :sort="state.sort" :direction="state.direction" @sort="sortBy">Estado</SortableHead>
                        <TableHead class="text-right">Acciones</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableEmpty v-if="purchases.data.length === 0" :colspan="7" />
                    <TableRow v-for="p in purchases.data" :key="p.id">
                        <TableCell class="tabular font-medium">{{ p.number }}</TableCell>
                        <TableCell class="tabular text-muted-foreground">{{ formatDate(p.date) }}</TableCell>
                        <TableCell>{{ p.supplier }}</TableCell>
                        <TableCell class="text-muted-foreground">{{ p.supplier_document ?? '—' }}</TableCell>
                        <TableCell class="tabular text-right">{{ formatMoney(p.total) }}</TableCell>
                        <TableCell><PurchaseStatusBadge :status="p.status" /></TableCell>
                        <TableCell>
                            <div class="flex justify-end">
                                <Button variant="ghost" size="icon" as-child :title="`Ver ${p.number}`">
                                    <Link :href="route('purchases.show', { purchase: p.id })" :aria-label="`Ver compra ${p.number}`"><Eye /></Link>
                                </Button>
                            </div>
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>

            <TablePagination :meta="purchases" @page="goToPage" />
        </Card>
    </AppLayout>
</template>
