<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/vue3';
import { Lock, ShieldCheck } from 'lucide-vue-next';

interface RoleRow {
    id: number;
    name: string;
    label: string;
    users_count: number;
    permissions_count: number;
    is_system: boolean;
    is_locked: boolean;
}

defineProps<{ roles: RoleRow[] }>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Roles y permisos', href: '/roles' }];
</script>

<template>
    <Head title="Roles y permisos" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageHeader
            title="Roles y permisos"
            description="Define qué puede hacer cada rol en cada módulo. Los permisos se validan siempre en el servidor."
        />

        <Card>
            <Table>
                <TableHeader>
                    <TableRow class="hover:bg-transparent">
                        <TableHead>Rol</TableHead>
                        <TableHead class="text-right">Usuarios</TableHead>
                        <TableHead class="text-right">Permisos</TableHead>
                        <TableHead class="text-right">Acciones</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="role in roles" :key="role.id">
                        <TableCell class="font-medium">
                            <span class="inline-flex items-center gap-2">
                                <ShieldCheck class="size-4 text-primary" />
                                {{ role.label }}
                                <Badge v-if="role.is_locked" variant="secondary"><Lock class="size-3" /> Acceso total</Badge>
                            </span>
                        </TableCell>
                        <TableCell class="tabular text-right">{{ role.users_count }}</TableCell>
                        <TableCell class="tabular text-right">{{ role.permissions_count }}</TableCell>
                        <TableCell class="text-right">
                            <Button variant="outline" size="sm" as-child>
                                <Link :href="route('roles.edit', { role: role.id })">{{ role.is_locked ? 'Ver' : 'Configurar' }}</Link>
                            </Button>
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </Card>
    </AppLayout>
</template>
