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
import { formatMoney } from '@/lib/format';
import type { BreadcrumbItem, Paginated, SelectOption, TableFilters } from '@/types';
import { Head, Link } from '@inertiajs/vue3';
import { Pencil, Plus, Power, Search } from 'lucide-vue-next';

interface CustomerRow {
    id: number;
    document_type: string;
    document_number: string;
    name: string;
    trade_name: string | null;
    phone: string | null;
    email: string | null;
    credit_limit: string;
    is_active: boolean;
}

const props = defineProps<{
    customers: Paginated<CustomerRow>;
    filters: TableFilters & { status: string; document_type: string };
    documentTypes: SelectOption[];
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Clientes', href: '/clientes' }];

const { can } = usePermissions();
const { state, sortBy, setFilter, goToPage } = useServerTable(() => route('customers.index'), { ...props.filters });
const { target, processing, confirm } = useToggleConfirm<CustomerRow>('customers.toggle-active', 'customer');
const typeLabel = (value: string) => props.documentTypes.find((t) => t.value === value)?.label ?? value;
</script>

<template>
    <Head title="Clientes" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageHeader title="Clientes" description="Personas y empresas a las que se vende. Los clientes no se eliminan: se desactivan.">
            <template #actions>
                <ExportMenu list="clientes" permission="customers.export" />
                <Button v-if="can('customers.create')" as-child>
                    <Link :href="route('customers.create')"><Plus /> Nuevo cliente</Link>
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
                        aria-label="Buscar clientes"
                    />
                </div>
                <NativeSelect
                    :model-value="state.document_type"
                    class="sm:w-48"
                    aria-label="Tipo de documento"
                    @update:model-value="setFilter('document_type', $event)"
                >
                    <option value="">Todos los documentos</option>
                    <option v-for="t in documentTypes" :key="t.value" :value="t.value">{{ t.label }}</option>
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
                        <SortableHead column="name" :sort="state.sort" :direction="state.direction" @sort="sortBy">Cliente</SortableHead>
                        <SortableHead column="document_number" :sort="state.sort" :direction="state.direction" @sort="sortBy">Documento</SortableHead>
                        <TableHead>Contacto</TableHead>
                        <SortableHead column="credit_limit" :sort="state.sort" :direction="state.direction" class="text-right" @sort="sortBy"
                            >Límite de crédito</SortableHead
                        >
                        <SortableHead column="is_active" :sort="state.sort" :direction="state.direction" @sort="sortBy">Estado</SortableHead>
                        <TableHead class="text-right">Acciones</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableEmpty v-if="customers.data.length === 0" :colspan="6" />
                    <TableRow v-for="c in customers.data" :key="c.id">
                        <TableCell class="font-medium">
                            <Link :href="route('customers.show', { customer: c.id })" class="text-primary hover:underline dark:text-blue-400">{{ c.name }}</Link>
                            <span v-if="c.trade_name" class="block text-xs font-normal text-muted-foreground">{{ c.trade_name }}</span>
                        </TableCell>
                        <TableCell class="tabular">
                            <span class="text-xs text-muted-foreground">{{ typeLabel(c.document_type) }}</span>
                            <span class="block">{{ c.document_number }}</span>
                        </TableCell>
                        <TableCell class="text-muted-foreground">
                            <span v-if="c.phone" class="block">{{ c.phone }}</span>
                            <span v-if="c.email" class="block text-xs">{{ c.email }}</span>
                        </TableCell>
                        <TableCell class="tabular text-right">{{ formatMoney(c.credit_limit) }}</TableCell>
                        <TableCell><StatusBadge :active="c.is_active" /></TableCell>
                        <TableCell>
                            <div v-if="can('customers.edit')" class="flex justify-end gap-1">
                                <Button variant="ghost" size="icon" as-child :title="`Editar ${c.name}`">
                                    <Link :href="route('customers.edit', { customer: c.id })" :aria-label="`Editar ${c.name}`"><Pencil /></Link>
                                </Button>
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    :title="c.is_active ? 'Desactivar' : 'Activar'"
                                    :aria-label="(c.is_active ? 'Desactivar ' : 'Activar ') + c.name"
                                    @click="target = c"
                                >
                                    <Power :class="c.is_active ? 'text-destructive' : 'text-success'" />
                                </Button>
                            </div>
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>

            <TablePagination :meta="customers" @page="goToPage" />
        </Card>

        <ConfirmDialog
            :open="target !== null"
            :title="target?.is_active ? 'Desactivar cliente' : 'Activar cliente'"
            :description="
                target?.is_active
                    ? `${target?.name} no podrá usarse en nuevas operaciones. Su historial se conserva.`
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
