<?php

declare(strict_types=1);

namespace App\Modules\Reports\Services;

use Illuminate\Support\Facades\DB;

/**
 * Reportes de la demo. Cada reporte devuelve columnas, filas y (opcional) totales.
 * Solo cuentan documentos vigentes (no anulados). Sin IGV: no hay regla tributaria definida.
 */
class ReportService
{
    public const TYPES = [
        'sales' => 'Ventas por período',
        'collections' => 'Cobranzas por período',
        'receivables' => 'Cuentas por cobrar por cliente',
        'stock' => 'Stock actual y mínimos',
    ];

    /** Columnas monetarias (se alinean a la derecha y son numéricas en Excel). */
    public const MONEY_KEYS = ['total', 'amount', 'pending', 'overdue'];

    /**
     * @return array{columns: array<string, string>, rows: list<array<string, string>>, totals: array<string, string>}
     */
    public function run(string $type, string $from, string $to): array
    {
        return match ($type) {
            'sales' => $this->sales($from, $to),
            'collections' => $this->collections($from, $to),
            'receivables' => $this->receivables(),
            'stock' => $this->stock(),
            default => throw new \InvalidArgumentException('Reporte desconocido.'),
        };
    }

    /** @return array{columns: array<string, string>, rows: list<array<string, string>>, totals: array<string, string>} */
    private function sales(string $from, string $to): array
    {
        $rows = DB::table('sales')->join('customers', 'customers.id', '=', 'sales.customer_id')
            ->where('sales.status', 'completed')->whereBetween('sales.sale_date', [$from, $to])
            ->orderBy('sales.sale_date')->orderBy('sales.id')
            ->get(['sales.number', 'sales.sale_date', 'customers.name', 'sales.payment_type', 'sales.total']);

        $total = '0';
        $out = [];
        foreach ($rows as $r) {
            $total = bcadd($total, (string) $r->total, 2);
            $out[] = ['number' => $r->number, 'date' => (string) $r->sale_date, 'customer' => $r->name,
                'payment' => $r->payment_type === 'cash' ? 'Contado' : 'Crédito', 'total' => bcadd((string) $r->total, '0', 2)];
        }

        return [
            'columns' => ['number' => 'Venta', 'date' => 'Fecha', 'customer' => 'Cliente', 'payment' => 'Pago', 'total' => 'Total'],
            'rows' => $out, 'totals' => ['total' => $total],
        ];
    }

    /** @return array{columns: array<string, string>, rows: list<array<string, string>>, totals: array<string, string>} */
    private function collections(string $from, string $to): array
    {
        $methods = ['cash' => 'Efectivo', 'transfer' => 'Transferencia', 'deposit' => 'Depósito', 'other' => 'Otro'];
        $rows = DB::table('collections')->join('customers', 'customers.id', '=', 'collections.customer_id')
            ->join('sales', 'sales.id', '=', 'collections.sale_id')
            ->where('collections.status', 'active')->whereBetween('collections.collection_date', [$from, $to])
            ->orderBy('collections.collection_date')->orderBy('collections.id')
            ->get(['collections.number', 'collections.collection_date', 'customers.name', 'sales.number as sale', 'collections.method', 'collections.amount']);

        $total = '0';
        $out = [];
        foreach ($rows as $r) {
            $total = bcadd($total, (string) $r->amount, 2);
            $out[] = ['number' => $r->number, 'date' => (string) $r->collection_date, 'customer' => $r->name, 'sale' => $r->sale,
                'method' => $methods[$r->method] ?? $r->method, 'amount' => bcadd((string) $r->amount, '0', 2)];
        }

        return [
            'columns' => ['number' => 'Cobranza', 'date' => 'Fecha', 'customer' => 'Cliente', 'sale' => 'Venta', 'method' => 'Medio', 'amount' => 'Monto'],
            'rows' => $out, 'totals' => ['amount' => $total],
        ];
    }

    /** @return array{columns: array<string, string>, rows: list<array<string, string>>, totals: array<string, string>} */
    private function receivables(): array
    {
        $today = now()->toDateString();
        $rows = DB::table('installments as i')
            ->join('sales as s', 's.id', '=', 'i.sale_id')->join('customers as c', 'c.id', '=', 's.customer_id')
            ->where('s.status', 'completed')->whereColumn('i.paid_amount', '<', 'i.amount')
            ->groupBy('c.id', 'c.name')->orderBy('c.name')
            ->selectRaw('c.name, sum(i.amount - i.paid_amount) as pending, sum(case when i.due_date < ? then i.amount - i.paid_amount else 0 end) as overdue, min(i.due_date) as next_due', [$today])
            ->get();

        $pending = '0';
        $overdue = '0';
        $out = [];
        foreach ($rows as $r) {
            $pending = bcadd($pending, (string) $r->pending, 2);
            $overdue = bcadd($overdue, (string) $r->overdue, 2);
            $out[] = ['customer' => $r->name, 'pending' => bcadd((string) $r->pending, '0', 2), 'overdue' => bcadd((string) $r->overdue, '0', 2), 'next_due' => (string) $r->next_due];
        }

        return [
            'columns' => ['customer' => 'Cliente', 'pending' => 'Saldo pendiente', 'overdue' => 'Vencido', 'next_due' => 'Cuota más antigua'],
            'rows' => $out, 'totals' => ['pending' => $pending, 'overdue' => $overdue],
        ];
    }

    /** @return array{columns: array<string, string>, rows: list<array<string, string>>, totals: array<string, string>} */
    private function stock(): array
    {
        $rows = DB::table('products as p')->join('units as u', 'u.id', '=', 'p.unit_id')
            ->leftJoin('stock_levels as sl', 'sl.product_id', '=', 'p.id')
            ->where('p.is_inventoried', true)->where('p.is_active', true)
            ->groupBy('p.id', 'p.sku', 'p.name', 'p.min_stock', 'u.code')->orderBy('p.name')
            ->selectRaw('p.sku, p.name, u.code as unit, p.min_stock, coalesce(sum(sl.quantity), 0) as quantity')
            ->get();

        $out = [];
        foreach ($rows as $r) {
            $low = bccomp((string) $r->min_stock, '0', 3) > 0 && bccomp((string) $r->quantity, (string) $r->min_stock, 3) <= 0;
            $out[] = ['sku' => $r->sku, 'name' => $r->name, 'unit' => $r->unit, 'quantity' => bcadd((string) $r->quantity, '0', 3),
                'min_stock' => bcadd((string) $r->min_stock, '0', 3), 'state' => $low ? 'Bajo mínimo' : 'Normal'];
        }

        return [
            'columns' => ['sku' => 'SKU', 'name' => 'Producto', 'unit' => 'Unidad', 'quantity' => 'Stock', 'min_stock' => 'Mínimo', 'state' => 'Estado'],
            'rows' => $out, 'totals' => [],
        ];
    }
}
