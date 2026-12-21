<script setup lang="ts">
import ExportMenu from '@/components/ExportMenu.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import PageHeader from '@/components/PageHeader.vue';
import SortableHead from '@/components/SortableHead.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import TablePagination from '@/components/TablePagination.vue';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { Table, TableBody, TableCell, TableEmpty, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { usePermissions } from '@/composables/usePermissions';
import { useServerTable } from '@/composables/useServerTable';
import { useToggleConfirm } from '@/composables/useToggleConfirm';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem, Paginated, TableFilters } from '@/types';
import { Head, Link } from '@inertiajs/vue3';
import { Pencil, Plus, Power, Search } from 'lucide-vue-next';

interface SupplierRow {
    id: number;
    document_type: string;
    document_number: string;
    name: string;
    trade_name: string | null;
    phone: string | null;
    email: string | null;
    is_active: boolean;
}

const props = defineProps<{
    suppliers: Paginated<SupplierRow>;
    filters: TableFilters & { status: string };
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Proveedores', href: '/proveedores' }];

const { can } = usePermissions();
const { state, sortBy, setFilter, goToPage } = useServerTable(() => route('suppliers.index'), { ...props.filters });
const { target, processing, confirm } = useToggleConfirm<SupplierRow>('suppliers.toggle-active', 'supplier');
</script>

<template>
    <Head title="Proveedores" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageHeader title="Proveedores" description="Empresas y personas a las que se compra. Los proveedores no se eliminan: se desactivan.">
            <template #actions>
                <ExportMenu list="proveedores" permission="suppliers.export" />
                <Button v-if="can('suppliers.create')" as-child>
                    <Link :href="route('suppliers.create')"><Plus /> Nuevo proveedor</Link>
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
                        placeholder="Buscar por nombre, documento, correo o teléfono"
                        aria-label="Buscar proveedores"
                    />
                </div>
                <NativeSelect :model-value="state.status" class="sm:w-44" aria-label="Estado" @update:model-value="setFilter('status', $event)">
                    <option value="">Todos los estados</option>
                    <option value="active">Activos</option>
                    <option value="inactive">Inactivos</option>
                </NativeSelect>
            </div>

            <Table>
                <TableHeader>
                    <TableRow class="hover:bg-transparent">
                        <SortableHead column="name" :sort="state.sort" :direction="state.direction" @sort="sortBy">Proveedor</SortableHead>
                        <SortableHead column="document_number" :sort="state.sort" :direction="state.direction" @sort="sortBy">Documento</SortableHead>
                        <TableHead>Contacto</TableHead>
                        <SortableHead column="is_active" :sort="state.sort" :direction="state.direction" @sort="sortBy">Estado</SortableHead>
                        <TableHead class="text-right">Acciones</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableEmpty v-if="suppliers.data.length === 0" :colspan="5" />
                    <TableRow v-for="s in suppliers.data" :key="s.id">
                        <TableCell class="font-medium">
                            <Link :href="route('suppliers.show', { supplier: s.id })" class="text-primary hover:underline dark:text-blue-400">{{ s.name }}</Link>
                            <span v-if="s.trade_name" class="block text-xs font-normal text-muted-foreground">{{ s.trade_name }}</span>
                        </TableCell>
                        <TableCell class="tabular">
                            <span class="text-xs text-muted-foreground uppercase">{{ s.document_type }}</span>
                            <span class="block">{{ s.document_number }}</span>
                        </TableCell>
                        <TableCell class="text-muted-foreground">
                            <span v-if="s.phone" class="block">{{ s.phone }}</span>
                            <span v-if="s.email" class="block text-xs">{{ s.email }}</span>
                        </TableCell>
                        <TableCell><StatusBadge :active="s.is_active" /></TableCell>
                        <TableCell>
                            <div v-if="can('suppliers.edit')" class="flex justify-end gap-1">
                                <Button variant="ghost" size="icon" as-child :title="`Editar ${s.name}`">
                                    <Link :href="route('suppliers.edit', { supplier: s.id })" :aria-label="`Editar ${s.name}`"><Pencil /></Link>
                                </Button>
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    :title="s.is_active ? 'Desactivar' : 'Activar'"
                                    :aria-label="(s.is_active ? 'Desactivar ' : 'Activar ') + s.name"
                                    @click="target = s"
                                >
                                    <Power :class="s.is_active ? 'text-destructive' : 'text-success'" />
                                </Button>
                            </div>
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>

            <TablePagination :meta="suppliers" @page="goToPage" />
        </Card>

        <ConfirmDialog
            :open="target !== null"
            :title="target?.is_active ? 'Desactivar proveedor' : 'Activar proveedor'"
            :description="
                target?.is_active
                    ? `${target?.name} no podrá usarse en nuevas compras. Su historial se conserva.`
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
