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
        'products' => 'Productos más vendidos',
        'customers' => 'Ventas por cliente',
        'margin' => 'Margen estimado por producto',
        'purchases' => 'Compras por período',
        'payables' => 'Cuentas por pagar a proveedores',
    ];

    /** Columnas monetarias (se alinean a la derecha y son numéricas en Excel). */
    public const MONEY_KEYS = ['total', 'amount', 'pending', 'overdue', 'cost', 'margin'];

    /** Tipos que filtran por rango de fechas. */
    public const DATED = ['sales', 'collections', 'products', 'customers', 'margin', 'purchases'];

    /** tipo => [columna etiqueta, columna valor] del gráfico de barras. */
    private const CHARTS = [
        'products' => ['name', 'total'], 'customers' => ['customer', 'total'], 'margin' => ['name', 'margin'],
        'receivables' => ['customer', 'pending'], 'payables' => ['supplier', 'pending'],
    ];

    /**
     * @return array{columns: array<string, string>, rows: list<array<string, string>>, totals: array<string, string>, chart: list<array{label: string, value: float}>}
     */
    public function run(string $type, string $from, string $to): array
    {
        $report = match ($type) {
            'products' => $this->products($from, $to),
            'customers' => $this->customers($from, $to),
            'margin' => $this->margin($from, $to),
            'purchases' => $this->purchases($from, $to),
            'payables' => $this->payables(),
            'sales' => $this->sales($from, $to),
            'collections' => $this->collections($from, $to),
            'receivables' => $this->receivables(),
            'stock' => $this->stock(),
            default => throw new \InvalidArgumentException('Reporte desconocido.'),
        };

        $report['chart'] = [];
        if (isset(self::CHARTS[$type])) {
            [$label, $value] = self::CHARTS[$type];
            $report['chart'] = collect($report['rows'])->sortByDesc(fn (array $r) => (float) $r[$value])->take(8)
                ->map(fn (array $r) => ['label' => $r[$label], 'value' => (float) $r[$value]])->values()->all();
        }

        return $report;
    }

    /** Líneas vendidas (ventas vigentes) del período, agrupadas por producto. */
    private function soldByProduct(string $from, string $to): \Illuminate\Support\Collection
    {
        return DB::table('sale_items as i')->join('sales as s', 's.id', '=', 'i.sale_id')->join('products as p', 'p.id', '=', 'i.product_id')
            ->where('s.status', 'completed')->whereBetween('s.sale_date', [$from, $to])
            ->groupBy('p.id', 'p.sku', 'p.name')
            ->selectRaw('p.id, p.sku, p.name, sum(i.quantity) as quantity, sum(i.line_total) as total')
            ->orderByDesc('total')->get();
    }

    private function products(string $from, string $to): array
    {
        $total = '0';
        $out = [];
        foreach ($this->soldByProduct($from, $to) as $r) {
            $total = bcadd($total, (string) $r->total, 2);
            $out[] = ['sku' => $r->sku, 'name' => $r->name, 'quantity' => bcadd((string) $r->quantity, '0', 3), 'total' => bcadd((string) $r->total, '0', 2)];
        }

        return ['columns' => ['sku' => 'Código', 'name' => 'Producto', 'quantity' => 'Cantidad', 'total' => 'Vendido'], 'rows' => $out, 'totals' => ['total' => $total]];
    }

    private function customers(string $from, string $to): array
    {
        $rows = DB::table('sales as s')->join('customers as c', 'c.id', '=', 's.customer_id')
            ->where('s.status', 'completed')->whereBetween('s.sale_date', [$from, $to])
            ->groupBy('c.id', 'c.name')->selectRaw('c.name, count(*) as sales, sum(s.total) as total')->orderByDesc('total')->get();

        $total = '0';
        $out = [];
        foreach ($rows as $r) {
            $total = bcadd($total, (string) $r->total, 2);
            $out[] = ['customer' => $r->name, 'quantity' => (string) $r->sales, 'total' => bcadd((string) $r->total, '0', 2)];
        }

        return ['columns' => ['customer' => 'Cliente', 'quantity' => 'N.º de ventas', 'total' => 'Vendido'], 'rows' => $out, 'totals' => ['total' => $total]];
    }

    /**
     * Margen estimado: venta menos cantidad por el costo promedio ponderado de
     * todas las compras recibidas. Los productos sin compras (servicios) no tienen costo.
     */
    private function margin(string $from, string $to): array
    {
        $costs = DB::table('purchase_items as i')->join('purchases as p', 'p.id', '=', 'i.purchase_id')->where('p.status', 'received')
            ->groupBy('i.product_id')->selectRaw('i.product_id, sum(i.line_total) / sum(i.quantity) as cost')->pluck('cost', 'product_id');

        $totals = ['total' => '0', 'cost' => '0', 'margin' => '0'];
        $out = [];
        foreach ($this->soldByProduct($from, $to) as $r) {
            $cost = number_format((float) $r->quantity * (float) ($costs[$r->id] ?? 0), 2, '.', '');
            $margin = bcsub((string) $r->total, $cost, 2);
            $totals['total'] = bcadd($totals['total'], (string) $r->total, 2);
            $totals['cost'] = bcadd($totals['cost'], $cost, 2);
            $totals['margin'] = bcadd($totals['margin'], $margin, 2);
            $out[] = ['name' => $r->name, 'total' => bcadd((string) $r->total, '0', 2), 'cost' => $cost, 'margin' => $margin,
                'percent' => (float) $r->total > 0 ? number_format((float) $margin / (float) $r->total * 100, 1).' %' : '—'];
        }

        return ['columns' => ['name' => 'Producto', 'total' => 'Vendido', 'cost' => 'Costo estimado', 'margin' => 'Margen', 'percent' => 'Margen %'], 'rows' => $out, 'totals' => $totals];
    }

    private function purchases(string $from, string $to): array
    {
        $rows = DB::table('purchases as p')->join('suppliers as s', 's.id', '=', 'p.supplier_id')
            ->where('p.status', 'received')->whereBetween('p.purchase_date', [$from, $to])->orderBy('p.purchase_date')->orderBy('p.id')
            ->get(['p.number', 'p.purchase_date', 's.name', 'p.payment_type', 'p.total']);

        $total = '0';
        $out = [];
        foreach ($rows as $r) {
            $total = bcadd($total, (string) $r->total, 2);
            $out[] = ['number' => $r->number, 'date' => substr((string) $r->purchase_date, 0, 10), 'supplier' => $r->name,
                'payment' => $r->payment_type === 'credit' ? 'Crédito' : 'Contado', 'total' => bcadd((string) $r->total, '0', 2)];
        }

        return ['columns' => ['number' => 'Compra', 'date' => 'Fecha', 'supplier' => 'Proveedor', 'payment' => 'Pago', 'total' => 'Total'], 'rows' => $out, 'totals' => ['total' => $total]];
    }

    private function payables(): array
    {
        $today = now()->toDateString();
        $rows = DB::table('purchases as p')->join('suppliers as s', 's.id', '=', 'p.supplier_id')
            ->where('p.status', 'received')->where('p.payment_type', 'credit')->whereColumn('p.paid_amount', '<', 'p.total')
            ->groupBy('s.id', 's.name')->orderBy('s.name')
            ->selectRaw('s.name, sum(p.total - p.paid_amount) as pending, sum(case when p.due_date < ? then p.total - p.paid_amount else 0 end) as overdue', [$today])->get();

        $totals = ['pending' => '0', 'overdue' => '0'];
        $out = [];
        foreach ($rows as $r) {
            $totals['pending'] = bcadd($totals['pending'], (string) $r->pending, 2);
            $totals['overdue'] = bcadd($totals['overdue'], (string) $r->overdue, 2);
            $out[] = ['supplier' => $r->name, 'pending' => bcadd((string) $r->pending, '0', 2), 'overdue' => bcadd((string) $r->overdue, '0', 2)];
        }

        return ['columns' => ['supplier' => 'Proveedor', 'pending' => 'Saldo por pagar', 'overdue' => 'Vencido'], 'rows' => $out, 'totals' => $totals];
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
