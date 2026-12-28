<script setup lang="ts">
import ExportMenu from '@/components/ExportMenu.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import PageHeader from '@/components/PageHeader.vue';
import SortableHead from '@/components/SortableHead.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import TablePagination from '@/components/TablePagination.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { Table, TableBody, TableCell, TableEmpty, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { usePermissions } from '@/composables/usePermissions';
import { useServerTable } from '@/composables/useServerTable';
import { useToggleConfirm } from '@/composables/useToggleConfirm';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatMoney, formatQuantity } from '@/lib/format';
import type { BreadcrumbItem, Paginated, TableFilters } from '@/types';
import { Head, Link } from '@inertiajs/vue3';
import { ListTree, Pencil, Plus, Power, Search } from 'lucide-vue-next';

interface ProductRow {
    id: number;
    sku: string;
    name: string;
    category: string | null;
    unit: string;
    sale_price: string;
    weight_kg: string | null;
    is_inventoried: boolean;
    is_active: boolean;
}

const props = defineProps<{
    products: Paginated<ProductRow>;
    filters: TableFilters & { status: string; category: string };
    categories: { id: number; name: string }[];
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Productos', href: '/productos' }];

const { can } = usePermissions();
const { state, sortBy, setFilter, goToPage } = useServerTable(() => route('products.index'), { ...props.filters });
const { target, processing, confirm } = useToggleConfirm<ProductRow>('products.toggle-active', 'product');
</script>

<template>
    <Head title="Productos" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageHeader title="Productos" description="Catálogo de productos y servicios. Los productos no se eliminan: se desactivan.">
            <template #actions>
                <ExportMenu list="productos" permission="products.export" />
                <Button variant="outline" as-child>
                    <Link :href="route('catalogs.index')"><ListTree /> Categorías y unidades</Link>
                </Button>
                <Button v-if="can('products.create')" as-child>
                    <Link :href="route('products.create')"><Plus /> Nuevo producto</Link>
                </Button>
            </template>
        </PageHeader>

        <Card>
            <div class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center">
                <div class="relative flex-1">
                    <Search class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                    <Input v-model="state.search" class="pl-9" placeholder="Buscar por código o nombre" aria-label="Buscar productos" />
                </div>
                <NativeSelect
                    :model-value="state.category"
                    class="sm:w-48"
                    aria-label="Categoría"
                    @update:model-value="setFilter('category', $event)"
                >
                    <option value="">Todas las categorías</option>
                    <option v-for="c in categories" :key="c.id" :value="String(c.id)">{{ c.name }}</option>
                </NativeSelect>
                <NativeSelect :model-value="state.status" class="sm:w-44" aria-label="Estado" @update:model-value="setFilter('status', $event)">
                    <option value="">Todos los estados</option>
                    <option value="active">Activos</option>
                    <option value="inactive">Inactivos</option>
                </NativeSelect>
            </div>

            <Table>
                <TableHeader>
                    <TableRow class="hover:bg-transparent">
                        <SortableHead column="sku" :sort="state.sort" :direction="state.direction" @sort="sortBy">Código</SortableHead>
                        <SortableHead column="name" :sort="state.sort" :direction="state.direction" @sort="sortBy">Producto</SortableHead>
                        <TableHead>Categoría</TableHead>
                        <SortableHead column="weight_kg" :sort="state.sort" :direction="state.direction" class="text-right" @sort="sortBy">Kilos</SortableHead>
                        <SortableHead column="sale_price" :sort="state.sort" :direction="state.direction" class="text-right" @sort="sortBy"
                            >Precio</SortableHead
                        >
                        <SortableHead column="is_active" :sort="state.sort" :direction="state.direction" @sort="sortBy">Estado</SortableHead>
                        <TableHead class="text-right">Acciones</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableEmpty v-if="products.data.length === 0" :colspan="7" />
                    <TableRow v-for="p in products.data" :key="p.id">
                        <TableCell class="tabular font-medium">{{ p.sku }}</TableCell>
                        <TableCell>
                            {{ p.name }}
                            <Badge v-if="!p.is_inventoried" variant="secondary" class="ml-2">Sin control de stock</Badge>
                        </TableCell>
                        <TableCell class="text-muted-foreground">{{ p.category ?? '—' }}</TableCell>
                        <TableCell class="tabular text-right whitespace-nowrap">{{ p.weight_kg !== null && Number(p.weight_kg) > 0 ? `${formatQuantity(p.weight_kg)} kg` : '—' }}</TableCell>
                        <TableCell class="tabular text-right">
                            {{ formatMoney(p.sale_price) }}
                            <span class="text-xs text-muted-foreground">/ {{ p.unit }}</span>
                        </TableCell>
                        <TableCell><StatusBadge :active="p.is_active" /></TableCell>
                        <TableCell>
                            <div v-if="can('products.edit')" class="flex justify-end gap-1">
                                <Button variant="ghost" size="icon" as-child :title="`Editar ${p.name}`">
                                    <Link :href="route('products.edit', { product: p.id })" :aria-label="`Editar ${p.name}`"><Pencil /></Link>
                                </Button>
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    :title="p.is_active ? 'Desactivar' : 'Activar'"
                                    :aria-label="(p.is_active ? 'Desactivar ' : 'Activar ') + p.name"
                                    @click="target = p"
                                >
                                    <Power :class="p.is_active ? 'text-destructive' : 'text-success'" />
                                </Button>
                            </div>
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>

            <TablePagination :meta="products" @page="goToPage" />
        </Card>

        <ConfirmDialog
            :open="target !== null"
            :title="target?.is_active ? 'Desactivar producto' : 'Activar producto'"
            :description="
                target?.is_active
                    ? `${target?.name} no podrá usarse en nuevas operaciones. Su historial y su stock se conservan.`
                    : `${target?.name} volverá a estar disponible.`
            "
            :confirm-label="target?.is_active ? 'Desactivar' : 'Activar'"
            :destructive="target?.is_active"
            :processing="processing"
            @update:open="(v: boolean) => !v && (target = null)"
            @confirm="confirm"
        />
    </AppLayout>
</template>
