<script setup lang="ts">
import BarList from '@/components/BarList.vue';
import PageHeader from '@/components/PageHeader.vue';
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
import { FileText, Pencil } from 'lucide-vue-next';

const props = defineProps<{
    customer: {
        id: number;
        document_type: string;
        document_number: string;
        name: string;
        trade_name: string | null;
        address: string | null;
        phone: string | null;
        email: string | null;
        contact_name: string | null;
        credit_limit: string;
        price_tier: string;
        notes: string | null;
        is_active: boolean;
    };
    totals?: { count: number; amount: string; last: string | null };
    debt?: { pending: string; overdue: string; available: string };
    sales?: { id: number; number: string; sale_date: string; payment_type: string; status: string; total: string }[];
    collections?: { id: number; number: string; collection_date: string; amount: string; status: string }[];
    topProducts?: { label: string; value: number }[];
    containers?: { name: string; balance: number }[];
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Clientes', href: '/clientes' },
    { title: props.customer.name, href: '#' },
];
const { can } = usePermissions();
</script>

<template>
    <Head :title="customer.name" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageHeader :title="customer.name" :description="`${customer.document_type.toUpperCase()} ${customer.document_number}`">
            <template #actions>
                <Badge :variant="customer.is_active ? 'success' : 'destructive'">{{ customer.is_active ? 'Activo' : 'Inactivo' }}</Badge>
                <Badge variant="secondary">{{ customer.price_tier === 'wholesale' ? 'Precio mayorista' : 'Precio público' }}</Badge>
                <Button v-if="can('account_statements.view')" variant="outline" as-child>
                    <Link :href="route('statements.index', { customer: customer.id })"><FileText /> Estado de cuenta</Link>
                </Button>
                <Button v-if="can('customers.edit')" variant="outline" as-child>
                    <Link :href="route('customers.edit', { customer: customer.id })"><Pencil /> Editar</Link>
                </Button>
            </template>
        </PageHeader>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <StatCard
                v-if="totals"
                label="Comprado en total"
                :value="formatMoney(totals.amount)"
                :hint="`${totals.count} ventas · última ${formatDate(totals.last)}`"
            />
            <StatCard v-if="debt" label="Deuda actual" :value="formatMoney(debt.pending)" />
            <StatCard v-if="debt" label="Deuda vencida" :value="formatMoney(debt.overdue)" :alert="Number(debt.overdue) > 0" />
            <StatCard v-if="debt" label="Crédito disponible" :value="formatMoney(debt.available)" :hint="`Límite ${formatMoney(customer.credit_limit)}`" />
        </div>

        <div class="grid gap-4 lg:grid-cols-2">
            <Card>
                <CardHeader><CardTitle class="text-base">Datos de contacto</CardTitle></CardHeader>
                <CardContent class="grid gap-3 text-sm sm:grid-cols-2">
                    <div>
                        <p class="text-muted-foreground">Contacto</p>
                        <p>{{ customer.contact_name ?? '—' }}</p>
                    </div>
                    <div>
                        <p class="text-muted-foreground">Teléfono</p>
                        <p class="tabular">{{ customer.phone ?? '—' }}</p>
                    </div>
                    <div>
                        <p class="text-muted-foreground">Correo</p>
                        <p>{{ customer.email ?? '—' }}</p>
                    </div>
                    <div>
                        <p class="text-muted-foreground">Dirección</p>
                        <p>{{ customer.address ?? '—' }}</p>
                    </div>
                    <div v-if="containers" class="sm:col-span-2">
                        <p class="text-muted-foreground">Balones en su poder</p>
                        <p v-if="containers.length === 0">Ninguno</p>
                        <p v-for="c in containers" :key="c.name">{{ c.balance }} × {{ c.name }}</p>
                    </div>
                    <div v-if="customer.notes" class="sm:col-span-2">
                        <p class="text-muted-foreground">Observaciones</p>
                        <p>{{ customer.notes }}</p>
                    </div>
                </CardContent>
            </Card>
            <Card v-if="topProducts">
                <CardHeader><CardTitle class="text-base">Lo que más compra</CardTitle></CardHeader>
                <CardContent><BarList :items="topProducts" /></CardContent>
            </Card>
        </div>

        <Card v-if="sales">
            <CardHeader><CardTitle class="text-base">Últimas ventas</CardTitle></CardHeader>
            <Table>
                <TableHeader>
                    <TableRow class="hover:bg-transparent">
                        <TableHead>Venta</TableHead>
                        <TableHead>Fecha</TableHead>
                        <TableHead>Pago</TableHead>
                        <TableHead>Estado</TableHead>
                        <TableHead class="text-right">Total</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableEmpty v-if="sales.length === 0" :colspan="5" />
                    <TableRow v-for="s in sales" :key="s.id">
                        <TableCell class="tabular font-medium"
                            ><Link :href="route('sales.show', { sale: s.id })" class="hover:underline">{{ s.number }}</Link></TableCell
                        >
                        <TableCell class="tabular">{{ formatDate(s.sale_date.slice(0, 10)) }}</TableCell>
                        <TableCell>{{ s.payment_type === 'credit' ? 'Crédito' : 'Contado' }}</TableCell>
                        <TableCell
                            ><Badge :variant="s.status === 'annulled' ? 'destructive' : 'success'">{{
                                s.status === 'annulled' ? 'Anulada' : 'Vigente'
                            }}</Badge></TableCell
                        >
                        <TableCell class="tabular text-right">{{ formatMoney(s.total) }}</TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </Card>

        <Card v-if="collections">
            <CardHeader><CardTitle class="text-base">Últimos pagos</CardTitle></CardHeader>
            <Table>
                <TableHeader>
                    <TableRow class="hover:bg-transparent">
                        <TableHead>Recibo</TableHead>
                        <TableHead>Fecha</TableHead>
                        <TableHead>Estado</TableHead>
                        <TableHead class="text-right">Monto</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableEmpty v-if="collections.length === 0" :colspan="4" />
                    <TableRow v-for="c in collections" :key="c.id">
                        <TableCell class="tabular font-medium"
                            ><a :href="route('collections.pdf', { collection: c.id })" target="_blank" class="hover:underline">{{ c.number }}</a></TableCell
                        >
                        <TableCell class="tabular">{{ formatDate(c.collection_date.slice(0, 10)) }}</TableCell>
                        <TableCell
                            ><Badge :variant="c.status === 'annulled' ? 'destructive' : 'success'">{{
                                c.status === 'annulled' ? 'Anulada' : 'Vigente'
                            }}</Badge></TableCell
                        >
                        <TableCell class="tabular text-right">{{ formatMoney(c.amount) }}</TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </Card>
    </AppLayout>
</template>
