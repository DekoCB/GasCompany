<script setup lang="ts">
import BarList from '@/components/BarList.vue';
import PageHeader from '@/components/PageHeader.vue';
import PurchaseStatusBadge from '@/components/PurchaseStatusBadge.vue';
import StatCard from '@/components/StatCard.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableEmpty, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { usePermissions } from '@/composables/usePermissions';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDate, formatMoney } from '@/lib/format';
import type { BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/vue3';
import { Pencil } from 'lucide-vue-next';

const props = defineProps<{
    supplier: {
        id: number;
        document_type: string;
        document_number: string;
        name: string;
        address: string | null;
        phone: string | null;
        email: string | null;
        contact_name: string | null;
        notes: string | null;
        is_active: boolean;
    };
    totals?: { count: number; amount: string; pending: string; last: string | null };
    purchases?: { id: number; number: string; purchase_date: string; status: string; payment_type: string; total: string }[];
    topProducts?: { label: string; value: number }[];
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Proveedores', href: '/proveedores' },
    { title: props.supplier.name, href: '#' },
];
const { can } = usePermissions();
</script>

<template>
    <Head :title="supplier.name" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageHeader :title="supplier.name" :description="`${supplier.document_type.toUpperCase()} ${supplier.document_number}`">
            <template #actions>
                <Badge :variant="supplier.is_active ? 'success' : 'destructive'">{{ supplier.is_active ? 'Activo' : 'Inactivo' }}</Badge>
                <Button v-if="can('suppliers.edit')" variant="outline" as-child>
                    <Link :href="route('suppliers.edit', { supplier: supplier.id })"><Pencil /> Editar</Link>
                </Button>
            </template>
        </PageHeader>

        <div v-if="totals" class="grid gap-4 sm:grid-cols-3">
            <StatCard label="Comprado en total" :value="formatMoney(totals.amount)" :hint="`${totals.count} compras recibidas`" />
            <StatCard label="Saldo por pagar" :value="formatMoney(totals.pending)" />
            <StatCard label="Última compra" :value="formatDate(totals.last)" />
        </div>

        <div class="grid gap-4 lg:grid-cols-2">
            <Card>
                <CardHeader><CardTitle class="text-base">Datos de contacto</CardTitle></CardHeader>
                <CardContent class="grid gap-3 text-sm sm:grid-cols-2">
                    <div>
                        <p class="text-muted-foreground">Contacto</p>
                        <p>{{ supplier.contact_name ?? '—' }}</p>
                    </div>
                    <div>
                        <p class="text-muted-foreground">Teléfono</p>
                        <p class="tabular">{{ supplier.phone ?? '—' }}</p>
                    </div>
                    <div>
                        <p class="text-muted-foreground">Correo</p>
                        <p>{{ supplier.email ?? '—' }}</p>
                    </div>
                    <div>
                        <p class="text-muted-foreground">Dirección</p>
                        <p>{{ supplier.address ?? '—' }}</p>
                    </div>
                </CardContent>
            </Card>
            <Card v-if="topProducts">
                <CardHeader><CardTitle class="text-base">Productos más comprados</CardTitle></CardHeader>
                <CardContent><BarList :items="topProducts" /></CardContent>
            </Card>
        </div>

        <Card v-if="purchases">
            <CardHeader><CardTitle class="text-base">Últimas compras</CardTitle></CardHeader>
            <Table>
                <TableHeader>
                    <TableRow class="hover:bg-transparent">
                        <TableHead>Compra</TableHead>
                        <TableHead>Fecha</TableHead>
                        <TableHead>Pago</TableHead>
                        <TableHead>Estado</TableHead>
                        <TableHead class="text-right">Total</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableEmpty v-if="purchases.length === 0" :colspan="5" />
                    <TableRow v-for="p in purchases" :key="p.id">
                        <TableCell class="tabular font-medium"
                            ><Link :href="route('purchases.show', { purchase: p.id })" class="hover:underline">{{ p.number }}</Link></TableCell
                        >
                        <TableCell class="tabular">{{ formatDate(p.purchase_date.slice(0, 10)) }}</TableCell>
                        <TableCell>{{ p.payment_type === 'credit' ? 'Crédito' : 'Contado' }}</TableCell>
                        <TableCell><PurchaseStatusBadge :status="p.status" /></TableCell>
                        <TableCell class="tabular text-right">{{ formatMoney(p.total) }}</TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </Card>
    </AppLayout>
</template>
