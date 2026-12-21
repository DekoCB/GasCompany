<script setup lang="ts">
import ConfirmDialog from '@/components/ConfirmDialog.vue';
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
import { formatDateTime } from '@/lib/format';
import type { BreadcrumbItem, Paginated, SelectOption, TableFilters } from '@/types';
import { Head, Link, router } from '@inertiajs/vue3';
import { Pencil, Plus, Power, Search } from 'lucide-vue-next';
import { ref } from 'vue';

interface UserRow {
    id: number;
    name: string;
    email: string;
    phone: string | null;
    is_active: boolean;
    is_superadmin: boolean;
    roles: string[];
    last_login_at: string | null;
}

const props = defineProps<{
    users: Paginated<UserRow>;
    filters: TableFilters & { status: string; role: string };
    roleOptions: SelectOption[];
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Usuarios', href: '/usuarios' }];

const { can } = usePermissions();
const { state, sortBy, setFilter, goToPage } = useServerTable(() => route('users.index'), { ...props.filters });

// Confirmación de activar / desactivar.
const target = ref<UserRow | null>(null);
const processing = ref(false);

const confirmToggle = () => {
    if (!target.value) return;
    processing.value = true;
    router.patch(
        route('users.toggle-active', { user: target.value.id }),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                processing.value = false;
                target.value = null;
            },
        },
    );
};
</script>

<template>
    <Head title="Usuarios" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageHeader
            title="Usuarios"
            description="Cuentas de acceso al sistema. Los usuarios no se eliminan: se desactivan para conservar la trazabilidad."
        >
            <template #actions>
                <Button v-if="can('users.create')" as-child>
                    <Link :href="route('users.create')"><Plus /> Nuevo usuario</Link>
                </Button>
            </template>
        </PageHeader>

        <Card>
            <div class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center">
                <div class="relative flex-1">
                    <Search class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                    <Input v-model="state.search" class="pl-9" placeholder="Buscar por nombre, correo o teléfono" aria-label="Buscar usuarios" />
                </div>
                <NativeSelect
                    :model-value="state.status"
                    class="sm:w-44"
                    aria-label="Filtrar por estado"
                    @update:model-value="setFilter('status', $event)"
                >
                    <option value="">Todos los estados</option>
                    <option value="active">Activos</option>
                    <option value="inactive">Inactivos</option>
                </NativeSelect>
                <NativeSelect :model-value="state.role" class="sm:w-52" aria-label="Filtrar por rol" @update:model-value="setFilter('role', $event)">
                    <option value="">Todos los roles</option>
                    <option v-for="role in roleOptions" :key="role.value" :value="role.value">{{ role.label }}</option>
                </NativeSelect>
            </div>

            <Table>
                <TableHeader>
                    <TableRow class="hover:bg-transparent">
                        <SortableHead column="name" :sort="state.sort" :direction="state.direction" @sort="sortBy">Nombre</SortableHead>
                        <SortableHead column="email" :sort="state.sort" :direction="state.direction" @sort="sortBy">Usuario</SortableHead>
                        <TableHead>Roles</TableHead>
                        <SortableHead column="is_active" :sort="state.sort" :direction="state.direction" @sort="sortBy">Estado</SortableHead>
                        <SortableHead column="last_login_at" :sort="state.sort" :direction="state.direction" @sort="sortBy"
                            >Último acceso</SortableHead
                        >
                        <TableHead class="text-right">Acciones</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableEmpty v-if="users.data.length === 0" :colspan="6" />
                    <TableRow v-for="user in users.data" :key="user.id">
                        <TableCell class="font-medium">
                            {{ user.name }}
                            <span v-if="user.phone" class="block text-xs font-normal text-muted-foreground">{{ user.phone }}</span>
                        </TableCell>
                        <TableCell class="text-muted-foreground">{{ user.email }}</TableCell>
                        <TableCell>
                            <div class="flex flex-wrap gap-1">
                                <Badge v-for="role in user.roles" :key="role" :variant="user.is_superadmin ? 'default' : 'secondary'">{{
                                    role
                                }}</Badge>
                            </div>
                        </TableCell>
                        <TableCell>
                            <Badge :variant="user.is_active ? 'success' : 'secondary'">{{ user.is_active ? 'Activo' : 'Inactivo' }}</Badge>
                        </TableCell>
                        <TableCell class="tabular text-muted-foreground">{{ formatDateTime(user.last_login_at) }}</TableCell>
                        <TableCell>
                            <div v-if="can('users.edit')" class="flex justify-end gap-1">
                                <Button variant="ghost" size="icon" as-child :title="`Editar ${user.name}`">
                                    <Link :href="route('users.edit', { user: user.id })" :aria-label="`Editar ${user.name}`"><Pencil /></Link>
                                </Button>
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    :title="user.is_active ? 'Desactivar' : 'Activar'"
                                    :aria-label="(user.is_active ? 'Desactivar ' : 'Activar ') + user.name"
                                    @click="target = user"
                                >
                                    <Power :class="user.is_active ? 'text-destructive' : 'text-success'" />
                                </Button>
                            </div>
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>

            <TablePagination :meta="users" @page="goToPage" />
        </Card>

        <ConfirmDialog
            :open="target !== null"
            :title="target?.is_active ? 'Desactivar usuario' : 'Activar usuario'"
            :description="
                target?.is_active
                    ? `${target?.name} perderá el acceso de inmediato y se cerrarán sus sesiones abiertas. Su historial se conserva.`
                    : `${target?.name} podrá volver a iniciar sesión.`
            "
            :confirm-label="target?.is_active ? 'Desactivar' : 'Activar'"
            :destructive="target?.is_active"
            :processing="processing"
            @update:open="(v: boolean) => !v && (target = null)"
            @confirm="confirmToggle"
        />
    </AppLayout>
</template>
