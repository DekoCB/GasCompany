<script setup lang="ts">
import ExportMenu from '@/components/ExportMenu.vue';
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
import { formatDate, formatMoney, formatQuantity } from '@/lib/format';
import type { BreadcrumbItem, Paginated, TableFilters } from '@/types';
import { Head, Link } from '@inertiajs/vue3';
import { Eye, Plus, Search } from 'lucide-vue-next';

interface SaleRow {
    id: number;
    number: string;
    date: string;
    customer: string;
    payment_type: 'cash' | 'credit';
    status: 'completed' | 'annulled';
    total: string;
    kilos: string;
    paid: string | null;
    balance: string | null;
}

const props = defineProps<{
    sales: Paginated<SaleRow>;
    filters: TableFilters & { status: string; payment_type: string };
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Ventas', href: '/ventas' }];

const { can } = usePermissions();
const { state, sortBy, setFilter, goToPage } = useServerTable(() => route('sales.index'), { ...props.filters });
</script>

<template>
    <Head title="Ventas" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageHeader title="Ventas" description="Cada venta descuenta stock al registrarse. Las ventas a crédito generan sus cuotas automáticamente.">
            <template #actions>
                <ExportMenu list="ventas" permission="sales.export" />
                <Button v-if="can('sales.create')" as-child>
                    <Link :href="route('sales.create')"><Plus /> Nueva venta</Link>
                </Button>
            </template>
        </PageHeader>

        <Card>
            <div class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center">
                <div class="relative flex-1">
                    <Search class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                    <Input v-model="state.search" class="pl-9" placeholder="Buscar por número, cliente o documento" aria-label="Buscar ventas" />
                </div>
                <NativeSelect
                    :model-value="state.payment_type"
                    class="sm:w-44"
                    aria-label="Forma de pago"
                    @update:model-value="setFilter('payment_type', $event)"
                >
                    <option value="">Contado y crédito</option>
                    <option value="cash">Contado</option>
                    <option value="credit">Crédito</option>
                </NativeSelect>
                <NativeSelect :model-value="state.status" class="sm:w-44" aria-label="Estado" @update:model-value="setFilter('status', $event)">
                    <option value="">Todos los estados</option>
                    <option value="completed">Vigentes</option>
                    <option value="annulled">Anuladas</option>
                </NativeSelect>
            </div>

            <Table>
                <TableHeader>
                    <TableRow class="hover:bg-transparent">
                        <SortableHead column="sales.id" :sort="state.sort" :direction="state.direction" @sort="sortBy">Número</SortableHead>
                        <SortableHead column="sales.sale_date" :sort="state.sort" :direction="state.direction" @sort="sortBy">Fecha</SortableHead>
                        <SortableHead column="customers.name" :sort="state.sort" :direction="state.direction" @sort="sortBy">Cliente</SortableHead>
                        <TableHead>Pago</TableHead>
                        <TableHead class="text-right">Kilos</TableHead>
                        <SortableHead column="sales.total" :sort="state.sort" :direction="state.direction" class="text-right" @sort="sortBy"
                            >Total</SortableHead
                        >
                        <TableHead class="text-right">Pagó</TableHead>
                        <TableHead class="text-right">Saldo</TableHead>
                        <SortableHead column="sales.status" :sort="state.sort" :direction="state.direction" @sort="sortBy">Estado</SortableHead>
                        <TableHead class="text-right">Acciones</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableEmpty v-if="sales.data.length === 0" :colspan="10" />
                    <TableRow v-for="s in sales.data" :key="s.id">
                        <TableCell class="tabular font-medium whitespace-nowrap">{{ s.number }}</TableCell>
                        <TableCell class="tabular whitespace-nowrap text-muted-foreground">{{ formatDate(s.date) }}</TableCell>
                        <TableCell>{{ s.customer }}</TableCell>
                        <TableCell
                            ><Badge :variant="s.payment_type === 'credit' ? 'warning' : 'secondary'">{{
                                s.payment_type === 'credit' ? 'Crédito' : 'Contado'
                            }}</Badge></TableCell
                        >
                        <TableCell class="tabular text-right whitespace-nowrap text-muted-foreground">{{ Number(s.kilos) > 0 ? `${formatQuantity(s.kilos)} kg` : '—' }}</TableCell>
                        <TableCell class="tabular text-right whitespace-nowrap">{{ formatMoney(s.total) }}</TableCell>
                        <TableCell class="tabular text-right whitespace-nowrap text-success dark:text-emerald-400">{{ s.paid === null ? '—' : formatMoney(s.paid) }}</TableCell>
                        <TableCell
                            class="tabular text-right whitespace-nowrap"
                            :class="s.balance !== null && Number(s.balance) > 0 ? 'font-medium text-warning dark:text-amber-400' : 'text-muted-foreground'"
                            >{{ s.balance === null ? '—' : Number(s.balance) > 0 ? formatMoney(s.balance) : 'Pagado' }}</TableCell
                        >
                        <TableCell
                            ><Badge :variant="s.status === 'annulled' ? 'destructive' : 'success'">{{
                                s.status === 'annulled' ? 'Anulada' : 'Vigente'
                            }}</Badge></TableCell
                        >
                        <TableCell>
                            <div class="flex justify-end">
                                <Button variant="ghost" size="icon" as-child :title="`Ver ${s.number}`">
                                    <Link :href="route('sales.show', { sale: s.id })" :aria-label="`Ver venta ${s.number}`"><Eye /></Link>
                                </Button>
                            </div>
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>

            <TablePagination :meta="sales" @page="goToPage" />
        </Card>
    </AppLayout>
</template>
