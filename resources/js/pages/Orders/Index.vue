<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import SortableHead from '@/components/SortableHead.vue';
import TablePagination from '@/components/TablePagination.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { Table, TableBody, TableCell, TableEmpty, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { usePermissions } from '@/composables/usePermissions';
import { useServerTable } from '@/composables/useServerTable';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDateTime, formatMoney } from '@/lib/format';
import type { BreadcrumbItem, Paginated, TableFilters } from '@/types';
import { Head, Link } from '@inertiajs/vue3';
import { Eye, Plus, Search } from 'lucide-vue-next';

interface OrderRow {
    id: number;
    number: string;
    customer: string;
    creator: string | null;
    status: 'pending' | 'charged' | 'cancelled';
    total: string;
    created_at: string;
}

const props = defineProps<{ orders: Paginated<OrderRow>; filters: TableFilters & { status: string } }>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Pedidos', href: '/pedidos' }];
const { can } = usePermissions();
const { state, sortBy, setFilter, goToPage } = useServerTable(() => route('orders.index'), { ...props.filters });

const statusLabel = { pending: 'Pendiente de cobro', charged: 'Cobrado', cancelled: 'Anulado' } as const;
const statusVariant = { pending: 'warning', charged: 'success', cancelled: 'destructive' } as const;
</script>

<template>
    <Head title="Pedidos" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageHeader title="Pedidos" description="Almacén arma el pedido y aparece en Caja para cobrarlo. Al cobrarse se registra la venta y se descuenta el stock.">
            <template #actions>
                <Button v-if="can('orders.create')" as-child>
                    <Link :href="route('orders.create')"><Plus /> Nuevo pedido</Link>
                </Button>
            </template>
        </PageHeader>

        <Card>
            <div class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center">
                <div class="relative flex-1">
                    <Search class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                    <Input v-model="state.search" class="pl-9" placeholder="Buscar por número o cliente" aria-label="Buscar pedidos" />
                </div>
                <NativeSelect :model-value="state.status" class="sm:w-52" aria-label="Estado" @update:model-value="setFilter('status', $event)">
                    <option value="">Todos los estados</option>
                    <option value="pending">Pendientes de cobro</option>
                    <option value="charged">Cobrados</option>
                    <option value="cancelled">Anulados</option>
                </NativeSelect>
            </div>

            <Table>
                <TableHeader>
                    <TableRow class="hover:bg-transparent">
                        <SortableHead column="orders.id" :sort="state.sort" :direction="state.direction" @sort="sortBy">Número</SortableHead>
                        <TableHead>Registrado</TableHead>
                        <SortableHead column="customers.name" :sort="state.sort" :direction="state.direction" @sort="sortBy">Cliente</SortableHead>
                        <TableHead>Armado por</TableHead>
                        <SortableHead column="orders.total" :sort="state.sort" :direction="state.direction" class="text-right" @sort="sortBy">Total</SortableHead>
                        <SortableHead column="orders.status" :sort="state.sort" :direction="state.direction" @sort="sortBy">Estado</SortableHead>
                        <TableHead class="text-right">Acciones</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableEmpty v-if="orders.data.length === 0" :colspan="7" />
                    <TableRow v-for="o in orders.data" :key="o.id">
                        <TableCell class="tabular font-medium">{{ o.number }}</TableCell>
                        <TableCell class="tabular text-muted-foreground">{{ formatDateTime(o.created_at) }}</TableCell>
                        <TableCell>{{ o.customer }}</TableCell>
                        <TableCell class="text-muted-foreground">{{ o.creator ?? '—' }}</TableCell>
                        <TableCell class="tabular text-right">{{ formatMoney(o.total) }}</TableCell>
                        <TableCell><Badge :variant="statusVariant[o.status]">{{ statusLabel[o.status] }}</Badge></TableCell>
                        <TableCell>
                            <div class="flex justify-end">
                                <Button variant="ghost" size="icon" as-child :title="`Ver ${o.number}`">
                                    <Link :href="route('orders.show', { order: o.id })" :aria-label="`Ver pedido ${o.number}`"><Eye /></Link>
                                </Button>
                            </div>
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>

            <TablePagination :meta="orders" @page="goToPage" />
        </Card>
    </AppLayout>
</template>
