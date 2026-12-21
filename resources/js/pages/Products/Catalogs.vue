<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Table, TableBody, TableCell, TableEmpty, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { usePermissions } from '@/composables/usePermissions';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/vue3';
import { Check, Pencil, Plus, Power, X } from 'lucide-vue-next';
import { ref } from 'vue';

interface Category {
    id: number;
    name: string;
    is_active: boolean;
    products_count: number;
}
interface UnitRow {
    id: number;
    code: string;
    name: string;
    is_active: boolean;
    products_count: number;
}

defineProps<{ categories: Category[]; units: UnitRow[] }>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Productos', href: '/productos' },
    { title: 'Categorías y unidades', href: '#' },
];

const { can } = usePermissions();

// ---- Categorías -----------------------------------------------------------
const newCategory = useForm({ name: '' });
const addCategory = () => newCategory.post(route('categories.store'), { preserveScroll: true, onSuccess: () => newCategory.reset() });

const editingCategory = ref<number | null>(null);
const categoryForm = useForm({ name: '' });
const startCategory = (c: Category) => {
    editingCategory.value = c.id;
    categoryForm.name = c.name;
    categoryForm.clearErrors();
};
const saveCategory = (c: Category) =>
    categoryForm.put(route('categories.update', { category: c.id }), { preserveScroll: true, onSuccess: () => (editingCategory.value = null) });

// ---- Unidades -------------------------------------------------------------
const newUnit = useForm({ code: '', name: '' });
const addUnit = () => newUnit.post(route('units.store'), { preserveScroll: true, onSuccess: () => newUnit.reset() });

const editingUnit = ref<number | null>(null);
const unitForm = useForm({ code: '', name: '' });
const startUnit = (u: UnitRow) => {
    editingUnit.value = u.id;
    unitForm.code = u.code;
    unitForm.name = u.name;
    unitForm.clearErrors();
};
const saveUnit = (u: UnitRow) =>
    unitForm.put(route('units.update', { unit: u.id }), { preserveScroll: true, onSuccess: () => (editingUnit.value = null) });

const toggle = (name: string, param: string, id: number) => router.patch(route(name, { [param]: id }), {}, { preserveScroll: true });
</script>

<template>
    <Head title="Categorías y unidades" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageHeader title="Categorías y unidades" description="Datos de apoyo del catálogo. Se desactivan en lugar de eliminarse." />

        <div class="grid gap-6 lg:grid-cols-2">
            <!-- Categorías -->
            <Card>
                <CardHeader><CardTitle class="text-base">Categorías</CardTitle></CardHeader>
                <CardContent class="grid gap-4">
                    <form v-if="can('products.edit')" class="flex gap-2" @submit.prevent="addCategory">
                        <div class="grid flex-1 gap-1">
                            <Input v-model="newCategory.name" placeholder="Nueva categoría" aria-label="Nombre de la nueva categoría" required />
                            <InputError :message="newCategory.errors.name" />
                        </div>
                        <Button type="submit" :disabled="newCategory.processing"><Plus /> Agregar</Button>
                    </form>

                    <Table>
                        <TableHeader>
                            <TableRow class="hover:bg-transparent">
                                <TableHead>Nombre</TableHead>
                                <TableHead>Productos</TableHead>
                                <TableHead>Estado</TableHead>
                                <TableHead class="text-right">Acciones</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableEmpty v-if="categories.length === 0" :colspan="4" />
                            <TableRow v-for="c in categories" :key="c.id">
                                <TableCell class="font-medium">
                                    <template v-if="editingCategory === c.id">
                                        <Input v-model="categoryForm.name" aria-label="Nombre de la categoría" @keyup.enter="saveCategory(c)" />
                                        <InputError :message="categoryForm.errors.name" />
                                    </template>
                                    <template v-else>{{ c.name }}</template>
                                </TableCell>
                                <TableCell class="tabular text-muted-foreground">{{ c.products_count }}</TableCell>
                                <TableCell><StatusBadge :active="c.is_active" /></TableCell>
                                <TableCell>
                                    <div v-if="can('products.edit')" class="flex justify-end gap-1">
                                        <template v-if="editingCategory === c.id">
                                            <Button variant="ghost" size="icon" aria-label="Guardar" title="Guardar" @click="saveCategory(c)"
                                                ><Check class="text-success"
                                            /></Button>
                                            <Button variant="ghost" size="icon" aria-label="Cancelar" title="Cancelar" @click="editingCategory = null"
                                                ><X
                                            /></Button>
                                        </template>
                                        <template v-else>
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                :aria-label="`Editar ${c.name}`"
                                                title="Editar"
                                                @click="startCategory(c)"
                                                ><Pencil
                                            /></Button>
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                :aria-label="(c.is_active ? 'Desactivar ' : 'Activar ') + c.name"
                                                :title="c.is_active ? 'Desactivar' : 'Activar'"
                                                @click="toggle('categories.toggle-active', 'category', c.id)"
                                            >
                                                <Power :class="c.is_active ? 'text-destructive' : 'text-success'" />
                                            </Button>
                                        </template>
                                    </div>
                                </TableCell>
                            </TableRow>
                        </TableBody>
                    </Table>
                </CardContent>
            </Card>

            <!-- Unidades -->
            <Card>
                <CardHeader><CardTitle class="text-base">Unidades de medida</CardTitle></CardHeader>
                <CardContent class="grid gap-4">
                    <form v-if="can('products.edit')" class="flex gap-2" @submit.prevent="addUnit">
                        <div class="grid w-28 gap-1">
                            <Input v-model="newUnit.code" placeholder="Código" aria-label="Código de la nueva unidad" class="uppercase" required />
                            <InputError :message="newUnit.errors.code" />
                        </div>
                        <div class="grid flex-1 gap-1">
                            <Input v-model="newUnit.name" placeholder="Nombre" aria-label="Nombre de la nueva unidad" required />
                            <InputError :message="newUnit.errors.name" />
                        </div>
                        <Button type="submit" :disabled="newUnit.processing"><Plus /> Agregar</Button>
                    </form>

                    <Table>
                        <TableHeader>
                            <TableRow class="hover:bg-transparent">
                                <TableHead>Código</TableHead>
                                <TableHead>Nombre</TableHead>
                                <TableHead>Productos</TableHead>
                                <TableHead>Estado</TableHead>
                                <TableHead class="text-right">Acciones</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableEmpty v-if="units.length === 0" :colspan="5" />
                            <TableRow v-for="u in units" :key="u.id">
                                <TableCell class="tabular font-medium">
                                    <template v-if="editingUnit === u.id">
                                        <Input v-model="unitForm.code" aria-label="Código de la unidad" class="w-24 uppercase" />
                                        <InputError :message="unitForm.errors.code" />
                                    </template>
                                    <template v-else>{{ u.code }}</template>
                                </TableCell>
                                <TableCell>
                                    <template v-if="editingUnit === u.id">
                                        <Input v-model="unitForm.name" aria-label="Nombre de la unidad" @keyup.enter="saveUnit(u)" />
                                        <InputError :message="unitForm.errors.name" />
                                    </template>
                                    <template v-else>{{ u.name }}</template>
                                </TableCell>
                                <TableCell class="tabular text-muted-foreground">{{ u.products_count }}</TableCell>
                                <TableCell><StatusBadge :active="u.is_active" /></TableCell>
                                <TableCell>
                                    <div v-if="can('products.edit')" class="flex justify-end gap-1">
                                        <template v-if="editingUnit === u.id">
                                            <Button variant="ghost" size="icon" aria-label="Guardar" title="Guardar" @click="saveUnit(u)"
                                                ><Check class="text-success"
                                            /></Button>
                                            <Button variant="ghost" size="icon" aria-label="Cancelar" title="Cancelar" @click="editingUnit = null"
                                                ><X
                                            /></Button>
                                        </template>
                                        <template v-else>
                                            <Button variant="ghost" size="icon" :aria-label="`Editar ${u.code}`" title="Editar" @click="startUnit(u)"
                                                ><Pencil
                                            /></Button>
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                :aria-label="(u.is_active ? 'Desactivar ' : 'Activar ') + u.code"
                                                :title="u.is_active ? 'Desactivar' : 'Activar'"
                                                @click="toggle('units.toggle-active', 'unit', u.id)"
                                            >
                                                <Power :class="u.is_active ? 'text-destructive' : 'text-success'" />
                                            </Button>
                                        </template>
                                    </div>
                                </TableCell>
                            </TableRow>
                        </TableBody>
                    </Table>
                </CardContent>
            </Card>
        </div>
    </AppLayout>
</template>
