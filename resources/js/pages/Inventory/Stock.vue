<script setup lang="ts">
import ExportMenu from '@/components/ExportMenu.vue';
import InventoryTabs from '@/components/InventoryTabs.vue';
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
import { formatQuantity } from '@/lib/format';
import type { BreadcrumbItem, Paginated, TableFilters } from '@/types';
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeftRight, Search, SlidersHorizontal } from 'lucide-vue-next';

interface LevelRow {
    id: number;
    sku: string;
    product: string;
    warehouse: string;
    quantity: string;
    min_stock: string;
    is_low: boolean;
}

const props = defineProps<{
    levels: Paginated<LevelRow>;
    filters: TableFilters & { warehouse: string; low: string };
    warehouses: { id: number; name: string }[];
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Inventarios', href: '/inventario' }];

const { can } = usePermissions();
const { state, sortBy, setFilter, goToPage } = useServerTable(() => route('inventory.stock'), { ...props.filters });
</script>

<template>
    <Head title="Existencias" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageHeader title="Inventarios" description="Existencias actuales por almacén. Todo cambio de stock queda registrado en el kardex.">
            <template #actions>
                <ExportMenu list="existencias" permission="inventory.export" />
                <Button v-if="can('inventory.create')" variant="outline" as-child>
                    <Link :href="route('inventory.transfers.create')"><ArrowLeftRight /> Transferir</Link>
                </Button>
                <Button v-if="can('inventory.create')" as-child>
                    <Link :href="route('inventory.adjustments.create')"><SlidersHorizontal /> Ajustar stock</Link>
                </Button>
            </template>
        </PageHeader>

        <InventoryTabs current="stock" />

        <Card>
            <div class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center">
                <div class="relative flex-1">
                    <Search class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                    <Input v-model="state.search" class="pl-9" placeholder="Buscar por código o producto" aria-label="Buscar en existencias" />
                </div>
                <NativeSelect
                    :model-value="state.warehouse"
                    class="sm:w-52"
                    aria-label="Almacén"
                    @update:model-value="setFilter('warehouse', $event)"
                >
                    <option value="">Todos los almacenes</option>
                    <option v-for="w in warehouses" :key="w.id" :value="String(w.id)">{{ w.name }}</option>
                </NativeSelect>
                <NativeSelect :model-value="state.low" class="sm:w-48" aria-label="Nivel de stock" @update:model-value="setFilter('low', $event)">
                    <option value="">Todo el stock</option>
                    <option value="1">Stock bajo o mínimo</option>
                </NativeSelect>
            </div>

            <Table>
                <TableHeader>
                    <TableRow class="hover:bg-transparent">
                        <SortableHead column="products.sku" :sort="state.sort" :direction="state.direction" @sort="sortBy">Código</SortableHead>
                        <SortableHead column="products.name" :sort="state.sort" :direction="state.direction" @sort="sortBy">Producto</SortableHead>
                        <SortableHead column="warehouses.name" :sort="state.sort" :direction="state.direction" @sort="sortBy">Almacén</SortableHead>
                        <SortableHead column="stock_levels.quantity" :sort="state.sort" :direction="state.direction" class="text-right" @sort="sortBy"
                            >Existencia</SortableHead
                        >
                        <TableHead class="text-right">Mínimo</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableEmpty v-if="levels.data.length === 0" :colspan="5" />
                    <TableRow v-for="l in levels.data" :key="l.id">
                        <TableCell class="tabular font-medium">{{ l.sku }}</TableCell>
                        <TableCell>{{ l.product }}</TableCell>
                        <TableCell class="text-muted-foreground">{{ l.warehouse }}</TableCell>
                        <TableCell class="tabular text-right font-medium">
                            <Badge v-if="l.is_low" variant="warning" class="mr-2">Bajo</Badge>
                            {{ formatQuantity(l.quantity) }}
                        </TableCell>
                        <TableCell class="tabular text-right text-muted-foreground">{{ formatQuantity(l.min_stock) }}</TableCell>
                    </TableRow>
                </TableBody>
            </Table>

            <TablePagination :meta="levels" @page="goToPage" />
        </Card>
    </AppLayout>
</template>
