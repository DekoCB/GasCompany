<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Table, TableBody, TableCell, TableEmpty, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { usePermissions } from '@/composables/usePermissions';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDateTime, formatMoney } from '@/lib/format';
import type { BreadcrumbItem } from '@/types';
import { Head, useForm } from '@inertiajs/vue3';
import { Send } from 'lucide-vue-next';
import { computed } from 'vue';

interface Candidate {
    customer_id: number;
    name: string;
    email: string | null;
    total: string;
    overdue: string;
    count: number;
    last_sent: string | null;
    can_send: boolean;
    reason: string | null;
}
interface LogRow {
    id: number;
    time: string;
    customer: string | null;
    email: string | null;
    status: 'sent' | 'failed' | 'skipped';
    amount: string;
    count: number;
    error: string | null;
}

const props = defineProps<{ candidates: Candidate[]; mailer: string; log: LogRow[] }>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Notificaciones', href: '/notificaciones' }];
const { can } = usePermissions();

const form = useForm<{ customers: number[] }>({ customers: props.candidates.filter((c) => c.can_send).map((c) => c.customer_id) });
const sendable = computed(() => props.candidates.filter((c) => c.can_send));
const toggle = (id: number, on: boolean) => {
    form.customers = on ? [...new Set([...form.customers, id])] : form.customers.filter((x) => x !== id);
};
const submit = () =>
    form.post(route('notifications.send'), {
        preserveScroll: true,
        // Tras enviar, la lista cambia: se vuelve a marcar solo lo que sigue siendo enviable.
        onSuccess: () => (form.customers = props.candidates.filter((c) => c.can_send).map((c) => c.customer_id)),
    });

const statusLabel = { sent: 'Enviado', failed: 'Fallido', skipped: 'Omitido' } as const;
const statusVariant = { sent: 'success', failed: 'destructive', skipped: 'secondary' } as const;
</script>

<template>
    <Head title="Notificaciones" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageHeader
            title="Notificaciones"
            description="Recordatorios de pago por correo: cuotas vencidas o próximas a vencer, un correo por cliente."
        />

        <p
            v-if="mailer === 'log'"
            class="rounded-md border border-warning/40 bg-warning/10 p-3 text-sm text-foreground"
        >
            Modo demostración: el correo no sale a internet, solo se registra en el log del servidor. Configura el servicio de correo en el archivo
            .env para enviar de verdad.
        </p>

        <Card>
            <CardHeader class="flex-row items-center justify-between space-y-0">
                <CardTitle class="text-base">Clientes a recordar</CardTitle>
                <Button v-if="can('notifications.create')" :disabled="form.processing || form.customers.length === 0" @click="submit">
                    <Send /> Enviar seleccionados ({{ form.customers.length }})
                </Button>
            </CardHeader>
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead class="w-10"><span class="sr-only">Seleccionar</span></TableHead>
                        <TableHead>Cliente</TableHead>
                        <TableHead>Correo</TableHead>
                        <TableHead class="text-right">Cuotas</TableHead>
                        <TableHead class="text-right">Pendiente</TableHead>
                        <TableHead class="text-right">Vencido</TableHead>
                        <TableHead>Estado</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableEmpty v-if="candidates.length === 0" :colspan="7" />
                    <TableRow v-for="c in candidates" :key="c.customer_id">
                        <TableCell>
                            <Checkbox
                                :model-value="form.customers.includes(c.customer_id)"
                                :disabled="!c.can_send"
                                :aria-label="`Enviar recordatorio a ${c.name}`"
                                @update:model-value="toggle(c.customer_id, Boolean($event))"
                            />
                        </TableCell>
                        <TableCell class="font-medium">{{ c.name }}</TableCell>
                        <TableCell class="text-muted-foreground">{{ c.email ?? '—' }}</TableCell>
                        <TableCell class="tabular text-right">{{ c.count }}</TableCell>
                        <TableCell class="tabular text-right">{{ formatMoney(c.total) }}</TableCell>
                        <TableCell class="tabular text-right" :class="Number(c.overdue) > 0 ? 'text-destructive' : ''">{{
                            formatMoney(c.overdue)
                        }}</TableCell>
                        <TableCell class="text-sm text-muted-foreground">{{ c.can_send ? 'Listo para enviar' : c.reason }}</TableCell>
                    </TableRow>
                </TableBody>
            </Table>
            <p v-if="sendable.length === 0 && candidates.length > 0" class="p-4 text-sm text-muted-foreground">
                Ningún cliente está listo para recibir un recordatorio ahora.
            </p>
        </Card>

        <Card>
            <CardHeader><CardTitle class="text-base">Historial (últimos 50)</CardTitle></CardHeader>
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>Fecha</TableHead>
                        <TableHead>Cliente</TableHead>
                        <TableHead>Correo</TableHead>
                        <TableHead class="text-right">Monto</TableHead>
                        <TableHead>Estado</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableEmpty v-if="log.length === 0" :colspan="5" />
                    <TableRow v-for="l in log" :key="l.id">
                        <TableCell class="tabular text-muted-foreground">{{ formatDateTime(l.time) }}</TableCell>
                        <TableCell>{{ l.customer }}</TableCell>
                        <TableCell class="text-muted-foreground">{{ l.email ?? '—' }}</TableCell>
                        <TableCell class="tabular text-right">{{ formatMoney(l.amount) }}</TableCell>
                        <TableCell>
                            <Badge :variant="statusVariant[l.status]">{{ statusLabel[l.status] }}</Badge>
                            <span v-if="l.error" class="block text-xs text-muted-foreground">{{ l.error }}</span>
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </Card>
    </AppLayout>
</template>
