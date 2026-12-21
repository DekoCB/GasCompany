<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { usePermissions } from '@/composables/usePermissions';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { LoaderCircle } from 'lucide-vue-next';
import { computed } from 'vue';

interface MatrixModule {
    key: string;
    label: string;
    group: string;
    enabled: boolean;
    actions: { permission: string; label: string }[];
}

const props = defineProps<{
    role: { id: number; name: string; label: string; is_locked: boolean; permissions: string[] };
    matrix: MatrixModule[];
}>();

const { can } = usePermissions();
const readOnly = computed(() => props.role.is_locked || !can('roles.configure'));

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Roles y permisos', href: '/roles' },
    { title: props.role.label, href: '#' },
];

const form = useForm({ permissions: [...props.role.permissions] });

const has = (permission: string) => form.permissions.includes(permission);

const toggle = (permission: string, checked: boolean | 'indeterminate') => {
    form.permissions = checked === true ? [...new Set([...form.permissions, permission])] : form.permissions.filter((p) => p !== permission);
};

/** Marca o desmarca todas las acciones de un módulo. */
const toggleModule = (module: MatrixModule, checked: boolean | 'indeterminate') => {
    const names = module.actions.map((a) => a.permission);
    form.permissions = checked === true ? [...new Set([...form.permissions, ...names])] : form.permissions.filter((p) => !names.includes(p));
};

const moduleState = (module: MatrixModule): boolean | 'indeterminate' => {
    const granted = module.actions.filter((a) => has(a.permission)).length;
    if (granted === 0) return false;
    return granted === module.actions.length ? true : 'indeterminate';
};

// Todas las acciones posibles, en el orden en que aparecen, para las columnas.
const columns = computed(() => {
    const seen = new Map<string, string>();
    props.matrix.forEach((m) => m.actions.forEach((a) => seen.set(a.permission.split('.')[1], a.label)));
    return [...seen.entries()].map(([action, label]) => ({ action, label }));
});

const permissionFor = (module: MatrixModule, action: string) => module.actions.find((a) => a.permission === `${module.key}.${action}`)?.permission;

const submit = () => form.put(route('roles.update', { role: props.role.id }), { preserveScroll: true });
</script>

<template>
    <Head :title="`Rol: ${role.label}`" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageHeader
            :title="role.label"
            :description="
                role.is_locked
                    ? 'El superadministrador siempre tiene todos los permisos y no se puede modificar.'
                    : 'Marca las acciones permitidas para cada módulo.'
            "
        >
            <template #actions>
                <Button variant="outline" as-child><Link :href="route('roles.index')">Volver</Link></Button>
                <Button v-if="!readOnly" :disabled="form.processing" @click="submit">
                    <LoaderCircle v-if="form.processing" class="animate-spin" />
                    Guardar permisos
                </Button>
            </template>
        </PageHeader>

        <Card>
            <Table>
                <TableHeader>
                    <TableRow class="hover:bg-transparent">
                        <TableHead>Módulo</TableHead>
                        <TableHead class="text-center">Todo</TableHead>
                        <TableHead v-for="col in columns" :key="col.action" class="text-center">{{ col.label }}</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="module in matrix" :key="module.key">
                        <TableCell class="font-medium">
                            {{ module.label }}
                            <span class="block text-xs font-normal text-muted-foreground">{{ module.group }}</span>
                            <Badge v-if="!module.enabled" variant="warning" class="mt-1">Módulo desactivado</Badge>
                        </TableCell>
                        <TableCell class="text-center">
                            <Checkbox
                                :model-value="role.is_locked ? true : moduleState(module)"
                                :disabled="readOnly"
                                :aria-label="`Todos los permisos de ${module.label}`"
                                @update:model-value="toggleModule(module, $event)"
                            />
                        </TableCell>
                        <TableCell v-for="col in columns" :key="col.action" class="text-center">
                            <Checkbox
                                v-if="permissionFor(module, col.action)"
                                :model-value="role.is_locked ? true : has(permissionFor(module, col.action)!)"
                                :disabled="readOnly"
                                :aria-label="`${col.label} en ${module.label}`"
                                @update:model-value="toggle(permissionFor(module, col.action)!, $event)"
                            />
                            <span v-else class="text-muted-foreground/40" aria-hidden="true">—</span>
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </Card>
    </AppLayout>
</template>
