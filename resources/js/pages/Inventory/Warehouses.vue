<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import InventoryTabs from '@/components/InventoryTabs.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Table, TableBody, TableCell, TableEmpty, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { usePermissions } from '@/composables/usePermissions';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { Check, Pencil, Plus, Power, X } from 'lucide-vue-next';
import { computed, ref } from 'vue';

interface WarehouseRow {
    id: number;
    code: string;
    name: string;
    address: string | null;
    is_active: boolean;
}

defineProps<{ warehouses: WarehouseRow[] }>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Inventarios', href: '/inventario' },
    { title: 'Almacenes', href: '/inventario/almacenes' },
];

const { can } = usePermissions();
const pageErrors = computed(() => usePage().props.errors as Record<string, string>);

const created = useForm({ code: '', name: '', address: '' });
const add = () => created.post(route('warehouses.store'), { preserveScroll: true, onSuccess: () => created.reset() });

const editing = ref<number | null>(null);
const edited = useForm({ code: '', name: '', address: '' });
const start = (w: WarehouseRow) => {
    editing.value = w.id;
    edited.code = w.code;
    edited.name = w.name;
    edited.address = w.address ?? '';
    edited.clearErrors();
};
const save = (w: WarehouseRow) =>
    edited.put(route('warehouses.update', { warehouse: w.id }), { preserveScroll: true, onSuccess: () => (editing.value = null) });

const toggle = (w: WarehouseRow) => router.patch(route('warehouses.toggle-active', { warehouse: w.id }), {}, { preserveScroll: true });
</script>

<template>
    <Head title="Almacenes" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageHeader title="Almacenes" description="Ubicaciones donde se guarda el stock. Un almacén con existencias no se puede desactivar." />

        <InventoryTabs current="warehouses" />

        <Card>
            <CardContent class="grid gap-4 pt-6">
                <form v-if="can('inventory.configure')" class="grid gap-2 sm:grid-cols-[8rem_1fr_1fr_auto]" @submit.prevent="add">
                    <div class="grid gap-1">
                        <Input v-model="created.code" placeholder="Código" aria-label="Código del almacén" class="uppercase" required />
                        <InputError :message="created.errors.code" />
                    </div>
                    <div class="grid gap-1">
                        <Input v-model="created.name" placeholder="Nombre" aria-label="Nombre del almacén" required />
                        <InputError :message="created.errors.name" />
                    </div>
                    <div class="grid gap-1">
                        <Input v-model="created.address" placeholder="Dirección (opcional)" aria-label="Dirección del almacén" />
                        <InputError :message="created.errors.address" />
                    </div>
                    <Button type="submit" :disabled="created.processing"><Plus /> Agregar</Button>
                </form>

                <InputError :message="pageErrors.warehouse" />

                <Table>
                    <TableHeader>
                        <TableRow class="hover:bg-transparent">
                            <TableHead>Código</TableHead>
                            <TableHead>Nombre</TableHead>
                            <TableHead>Dirección</TableHead>
                            <TableHead>Estado</TableHead>
                            <TableHead class="text-right">Acciones</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableEmpty v-if="warehouses.length === 0" :colspan="5" />
                        <TableRow v-for="w in warehouses" :key="w.id">
                            <TableCell class="tabular font-medium">
                                <template v-if="editing === w.id">
                                    <Input v-model="edited.code" aria-label="Código" class="w-28 uppercase" />
                                    <InputError :message="edited.errors.code" />
                                </template>
                                <template v-else>{{ w.code }}</template>
                            </TableCell>
                            <TableCell>
                                <template v-if="editing === w.id">
                                    <Input v-model="edited.name" aria-label="Nombre" />
                                    <InputError :message="edited.errors.name" />
                                </template>
                                <template v-else>{{ w.name }}</template>
                            </TableCell>
                            <TableCell class="text-muted-foreground">
                                <template v-if="editing === w.id">
                                    <Input v-model="edited.address" aria-label="Dirección" />
                                    <InputError :message="edited.errors.address" />
                                </template>
                                <template v-else>{{ w.address ?? '—' }}</template>
                            </TableCell>
                            <TableCell><StatusBadge :active="w.is_active" /></TableCell>
                            <TableCell>
                                <div v-if="can('inventory.configure')" class="flex justify-end gap-1">
                                    <template v-if="editing === w.id">
                                        <Button variant="ghost" size="icon" aria-label="Guardar" title="Guardar" @click="save(w)"
                                            ><Check class="text-success"
                                        /></Button>
                                        <Button variant="ghost" size="icon" aria-label="Cancelar" title="Cancelar" @click="editing = null"
                                            ><X
                                        /></Button>
                                    </template>
                                    <template v-else>
                                        <Button variant="ghost" size="icon" :aria-label="`Editar ${w.name}`" title="Editar" @click="start(w)"
                                            ><Pencil
                                        /></Button>
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            :aria-label="(w.is_active ? 'Desactivar ' : 'Activar ') + w.name"
                                            :title="w.is_active ? 'Desactivar' : 'Activar'"
                                            @click="toggle(w)"
                                        >
                                            <Power :class="w.is_active ? 'text-destructive' : 'text-success'" />
                                        </Button>
                                    </template>
                                </div>
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </CardContent>
        </Card>
    </AppLayout>
</template>
