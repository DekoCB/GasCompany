<script setup lang="ts">
import ExportMenu from '@/components/ExportMenu.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import InputError from '@/components/InputError.vue';
import InventoryTabs from '@/components/InventoryTabs.vue';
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
import { formatDateTime, formatQuantity } from '@/lib/format';
import type { BreadcrumbItem, Paginated, TableFilters } from '@/types';
import { Head, useForm } from '@inertiajs/vue3';
import { Undo2 } from 'lucide-vue-next';
import { ref } from 'vue';

interface MovementRow {
    id: number;
    created_at: string;
    product: string;
    warehouse: string;
    direction: 'in' | 'out';
    reason: string;
    reason_label: string;
    quantity: string;
    balance_after: string;
    unit_cost: string | null;
    notes: string | null;
    user: string | null;
    is_reversal: boolean;
    can_reverse: boolean;
}

const props = defineProps<{
    movements: Paginated<MovementRow>;
    filters: TableFilters & { product: string; warehouse: string };
    products: { id: number; label: string }[];
    warehouses: { id: number; name: string }[];
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Inventarios', href: '/inventario' },
    { title: 'Kardex', href: '/inventario/kardex' },
];

const { can } = usePermissions();
const { state, sortBy, setFilter, goToPage } = useServerTable(() => route('inventory.kardex'), { ...props.filters });

// Reversión de un ajuste (movimiento compensatorio con motivo obligatorio).
const target = ref<MovementRow | null>(null);
const form = useForm({ reason: '' });
const confirmReverse = () => {
    if (!target.value) return;
    form.post(route('inventory.movements.reverse', { movement: target.value.id }), {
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
    <Head title="Kardex" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageHeader
            title="Kardex"
            description="Historial inmutable de movimientos. Un error se corrige con un movimiento compensatorio, nunca editando.">
            <template #actions><ExportMenu list="kardex" permission="inventory.export" /></template>
        </PageHeader>

        <InventoryTabs current="kardex" />

        <Card>
            <div class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center">
                <NativeSelect :model-value="state.product" class="flex-1" aria-label="Producto" @update:model-value="setFilter('product', $event)">
                    <option value="">Todos los productos</option>
                    <option v-for="p in products" :key="p.id" :value="String(p.id)">{{ p.label }}</option>
                </NativeSelect>
                <NativeSelect
                    :model-value="state.warehouse"
                    class="sm:w-52"
                    aria-label="Almacén"
                    @update:model-value="setFilter('warehouse', $event)"
                >
                    <option value="">Todos los almacenes</option>
                    <option v-for="w in warehouses" :key="w.id" :value="String(w.id)">{{ w.name }}</option>
                </NativeSelect>
            </div>

            <Table>
                <TableHeader>
                    <TableRow class="hover:bg-transparent">
                        <SortableHead column="created_at" :sort="state.sort" :direction="state.direction" @sort="sortBy">Fecha</SortableHead>
                        <TableHead>Producto</TableHead>
                        <TableHead>Almacén</TableHead>
                        <TableHead>Movimiento</TableHead>
                        <TableHead class="text-right">Cantidad</TableHead>
                        <TableHead class="text-right">Saldo</TableHead>
                        <TableHead>Usuario</TableHead>
                        <TableHead class="text-right">Acciones</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableEmpty v-if="movements.data.length === 0" :colspan="8" />
                    <TableRow v-for="m in movements.data" :key="m.id">
                        <TableCell class="tabular whitespace-nowrap text-muted-foreground">{{ formatDateTime(m.created_at) }}</TableCell>
                        <TableCell class="font-medium">{{ m.product }}</TableCell>
                        <TableCell class="text-muted-foreground">{{ m.warehouse }}</TableCell>
                        <TableCell>
                            <Badge :variant="m.direction === 'in' ? 'success' : 'warning'">{{ m.direction === 'in' ? 'Ingreso' : 'Salida' }}</Badge>
                            <span class="ml-2 text-sm">{{ m.reason_label }}</span>
                            <span v-if="m.notes" class="block text-xs text-muted-foreground">{{ m.notes }}</span>
                        </TableCell>
                        <TableCell class="tabular text-right" :class="m.direction === 'in' ? 'text-success' : 'text-destructive'">
                            {{ m.direction === 'in' ? '+' : '−' }}{{ formatQuantity(m.quantity) }}
                        </TableCell>
                        <TableCell class="tabular text-right font-medium">{{ formatQuantity(m.balance_after) }}</TableCell>
                        <TableCell class="text-muted-foreground">{{ m.user ?? '—' }}</TableCell>
                        <TableCell>
                            <div class="flex justify-end">
                                <Button
                                    v-if="can('inventory.annul') && m.can_reverse"
                                    variant="ghost"
                                    size="icon"
                                    title="Revertir ajuste"
                                    :aria-label="`Revertir movimiento ${m.id}`"
                                    @click="target = m"
                                >
                                    <Undo2 />
                                </Button>
                            </div>
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>

            <TablePagination :meta="movements" @page="goToPage" />
        </Card>

        <ConfirmDialog
            :open="target !== null"
            title="Revertir ajuste"
            description="Se registrará un movimiento de sentido contrario. El movimiento original se conserva en el kardex."
            confirm-label="Revertir"
            destructive
            :processing="form.processing"
            @update:open="close"
            @confirm="confirmReverse"
        >
            <div class="grid gap-2">
                <Label for="reverse-reason">Motivo</Label>
                <Input id="reverse-reason" v-model="form.reason" autocomplete="off" />
                <InputError :message="form.errors.reason" />
            </div>
        </ConfirmDialog>
    </AppLayout>
</template>
