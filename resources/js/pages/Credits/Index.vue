<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import SortableHead from '@/components/SortableHead.vue';
import TablePagination from '@/components/TablePagination.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { Table, TableBody, TableCell, TableEmpty, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { usePermissions } from '@/composables/usePermissions';
import { useServerTable } from '@/composables/useServerTable';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDate, formatMoney } from '@/lib/format';
import type { BreadcrumbItem, Paginated, TableFilters } from '@/types';
import { Head, Link } from '@inertiajs/vue3';
import { Eye, HandCoins, Search } from 'lucide-vue-next';

interface CreditRow {
    id: number;
    number: string;
    date: string;
    customer: string;
    total: string;
    pending: string;
    overdue: string;
    next_due: string | null;
}

const props = defineProps<{
    credits: Paginated<CreditRow>;
    filters: TableFilters & { state: string };
    totals: { pending: string; overdue: string };
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Créditos', href: '/creditos' }];

const { can } = usePermissions();
const { state, sortBy, setFilter, goToPage } = useServerTable(() => route('credits.index'), { ...props.filters });
</script>

<template>
    <Head title="Créditos" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageHeader
            title="Créditos"
            description="Cartera de ventas a crédito vigentes: saldos y vencimientos. Los créditos nacen al vender a crédito."
        />

        <div class="grid gap-4 sm:grid-cols-2">
            <Card>
                <CardContent class="pt-6">
                    <p class="text-sm text-muted-foreground">Saldo por cobrar</p>
                    <p class="tabular text-2xl font-semibold">{{ formatMoney(totals.pending) }}</p>
                </CardContent>
            </Card>
            <Card>
                <CardContent class="pt-6">
                    <p class="text-sm text-muted-foreground">De lo cual vencido</p>
                    <p class="tabular text-2xl font-semibold" :class="Number(totals.overdue) > 0 ? 'text-destructive' : ''">
                        {{ formatMoney(totals.overdue) }}
                    </p>
                </CardContent>
            </Card>
        </div>

        <Card>
            <div class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center">
                <div class="relative flex-1">
                    <Search class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                    <Input v-model="state.search" class="pl-9" placeholder="Buscar por venta, cliente o documento" aria-label="Buscar créditos" />
                </div>
                <NativeSelect :model-value="state.state" class="sm:w-48" aria-label="Situación" @update:model-value="setFilter('state', $event)">
                    <option value="">Todas las situaciones</option>
                    <option value="pending">Con saldo</option>
                    <option value="overdue">Con cuotas vencidas</option>
                    <option value="paid">Cancelados</option>
                </NativeSelect>
            </div>

            <Table>
                <TableHeader>
                    <TableRow class="hover:bg-transparent">
                        <SortableHead column="sales.id" :sort="state.sort" :direction="state.direction" @sort="sortBy">Venta</SortableHead>
                        <SortableHead column="customers.name" :sort="state.sort" :direction="state.direction" @sort="sortBy">Cliente</SortableHead>
                        <SortableHead column="sales.total" :sort="state.sort" :direction="state.direction" class="text-right" @sort="sortBy"
                            >Total</SortableHead
                        >
                        <SortableHead column="pending" :sort="state.sort" :direction="state.direction" class="text-right" @sort="sortBy"
                            >Saldo</SortableHead
                        >
                        <SortableHead column="next_due" :sort="state.sort" :direction="state.direction" @sort="sortBy"
                            >Próx. vencimiento</SortableHead
                        >
                        <TableHead class="text-right">Acciones</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableEmpty v-if="credits.data.length === 0" :colspan="6" />
                    <TableRow v-for="c in credits.data" :key="c.id">
                        <TableCell class="tabular font-medium">
                            {{ c.number }}
                            <span class="block text-xs font-normal text-muted-foreground">{{ formatDate(c.date) }}</span>
                        </TableCell>
                        <TableCell>{{ c.customer }}</TableCell>
                        <TableCell class="tabular text-right">{{ formatMoney(c.total) }}</TableCell>
                        <TableCell class="tabular text-right font-medium">
                            <Badge v-if="Number(c.overdue) > 0" variant="destructive" class="mr-2">Vencido {{ formatMoney(c.overdue) }}</Badge>
                            {{ formatMoney(c.pending) }}
                        </TableCell>
                        <TableCell class="tabular text-muted-foreground">{{ c.next_due ? formatDate(c.next_due) : 'Cancelado' }}</TableCell>
                        <TableCell>
                            <div class="flex justify-end gap-1">
                                <Button
                                    v-if="can('collections.create') && Number(c.pending) > 0"
                                    variant="ghost"
                                    size="icon"
                                    as-child
                                    title="Registrar cobranza"
                                >
                                    <Link :href="route('collections.create', { sale: c.id })" :aria-label="`Registrar cobranza de ${c.number}`"
                                        ><HandCoins
                                    /></Link>
                                </Button>
                                <Button v-if="can('sales.view')" variant="ghost" size="icon" as-child title="Ver venta y cuotas">
                                    <Link :href="route('sales.show', { sale: c.id })" :aria-label="`Ver venta ${c.number}`"><Eye /></Link>
                                </Button>
                            </div>
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>

            <TablePagination :meta="credits" @page="goToPage" />
        </Card>
    </AppLayout>
</template>
