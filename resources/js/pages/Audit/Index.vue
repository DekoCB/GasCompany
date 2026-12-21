<script setup lang="ts">
import ExportMenu from '@/components/ExportMenu.vue';
import PageHeader from '@/components/PageHeader.vue';
import SortableHead from '@/components/SortableHead.vue';
import TablePagination from '@/components/TablePagination.vue';
import { Badge } from '@/components/ui/badge';
import { Card } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { Table, TableBody, TableCell, TableEmpty, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { useServerTable } from '@/composables/useServerTable';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDateTime } from '@/lib/format';
import type { BreadcrumbItem, Paginated, SelectOption, TableFilters } from '@/types';
import { Head } from '@inertiajs/vue3';
import { Search } from 'lucide-vue-next';

interface LogRow {
    id: number;
    event: string;
    description: string;
    user: { name: string; email: string } | null;
    ip_address: string | null;
    properties: Record<string, unknown> | null;
    created_at: string | null;
}

const props = defineProps<{
    logs: Paginated<LogRow>;
    filters: TableFilters & { event: string };
    eventGroups: SelectOption[];
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Auditoría', href: '/auditoria' }];

const { state, sortBy, setFilter, goToPage } = useServerTable(() => route('audit.index'), { ...props.filters });

const variantFor = (event: string) => {
    if (event === 'auth.failed' || event === 'auth.lockout' || event.endsWith('deactivated')) return 'destructive';
    if (event.startsWith('auth.')) return 'secondary';
    return 'default';
};
</script>

<template>
    <Head title="Auditoría" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageHeader
            title="Auditoría"
            description="Historial de operaciones importantes. Los registros son de solo lectura: no se pueden editar ni eliminar.">
            <template #actions><ExportMenu list="auditoria" permission="audit.export" /></template>
        </PageHeader>

        <Card>
            <div class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center">
                <div class="relative flex-1">
                    <Search class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                    <Input
                        v-model="state.search"
                        class="pl-9"
                        placeholder="Buscar por evento, descripción o IP"
                        aria-label="Buscar en la auditoría"
                    />
                </div>
                <NativeSelect
                    :model-value="(state as any).event"
                    class="sm:w-56"
                    aria-label="Filtrar por tipo de evento"
                    @update:model-value="setFilter('event', $event)"
                >
                    <option value="">Todos los eventos</option>
                    <option v-for="group in eventGroups" :key="group.value" :value="group.value">{{ group.label }}</option>
                </NativeSelect>
            </div>

            <Table>
                <TableHeader>
                    <TableRow class="hover:bg-transparent">
                        <SortableHead column="created_at" :sort="state.sort" :direction="state.direction" @sort="sortBy">Fecha</SortableHead>
                        <TableHead>Usuario</TableHead>
                        <SortableHead column="event" :sort="state.sort" :direction="state.direction" @sort="sortBy">Evento</SortableHead>
                        <TableHead>Descripción</TableHead>
                        <TableHead>IP</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableEmpty v-if="logs.data.length === 0" :colspan="5" />
                    <TableRow v-for="log in logs.data" :key="log.id">
                        <TableCell class="tabular whitespace-nowrap text-muted-foreground">{{ formatDateTime(log.created_at) }}</TableCell>
                        <TableCell>
                            <template v-if="log.user">
                                <span class="font-medium">{{ log.user.name }}</span>
                                <span class="block text-xs text-muted-foreground">{{ log.user.email }}</span>
                            </template>
                            <span v-else class="text-muted-foreground">—</span>
                        </TableCell>
                        <TableCell
                            ><Badge :variant="variantFor(log.event)">{{ log.event }}</Badge></TableCell
                        >
                        <TableCell>
                            {{ log.description }}
                            <span v-if="log.properties?.email" class="block text-xs text-muted-foreground">{{ log.properties.email }}</span>
                        </TableCell>
                        <TableCell class="tabular text-muted-foreground">{{ log.ip_address ?? '—' }}</TableCell>
                    </TableRow>
                </TableBody>
            </Table>

            <TablePagination :meta="logs" @page="goToPage" />
        </Card>
    </AppLayout>
</template>
