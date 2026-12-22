<?php

declare(strict_types=1);

namespace App\Shared\Http;

use App\Http\Controllers\Controller;
use App\Modules\Containers\Models\ContainerMovement;
use App\Modules\Inventory\Enums\MovementReason;
use App\Shared\Exports\TabularDocument;
use App\Shared\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/** Exportación de los listados (CSV, Excel o PDF). Cada uno exige su permiso "modulo.export". */
class ExportController extends Controller
{
    /** Filas máximas en PDF: más que esto agota la memoria en hosting compartido. */
    private const PDF_LIMIT = 500;

    /** listado => [permiso, título] */
    private const LISTS = [
        'clientes' => ['customers.export', 'Clientes'],
        'productos' => ['products.export', 'Productos'],
        'proveedores' => ['suppliers.export', 'Proveedores'],
        'existencias' => ['inventory.export', 'Existencias por almacén'],
        'kardex' => ['inventory.export', 'Kardex'],
        'ventas' => ['sales.export', 'Ventas'],
        'compras' => ['purchases.export', 'Compras'],
        'cobranzas' => ['collections.export', 'Cobranzas'],
        'cuentas-por-pagar' => ['payables.export', 'Cuentas por pagar'],
        'envases' => ['containers.export', 'Envases en poder de clientes'],
        'auditoria' => ['audit.export', 'Auditoría'],
    ];

    public function __construct(private readonly AuditLogger $audit) {}

    public function __invoke(Request $request, string $list): Response
    {
        abort_unless(isset(self::LISTS[$list]), 404);
        [$permission, $title] = self::LISTS[$list];
        abort_unless($request->user()->can($permission), 403);

        $format = $request->validate(['format' => ['nullable', Rule::in(TabularDocument::FORMATS)]])['format'] ?? 'xlsx';
        [$columns, $rows, $money] = $this->data($list);

        $meta = [['Registros', (string) count($rows)]];
        if ($format === 'pdf' && count($rows) > self::PDF_LIMIT) {
            $meta[] = ['Nota', 'El PDF muestra los primeros '.self::PDF_LIMIT.' registros; usa Excel para el listado completo.'];
            $rows = array_slice($rows, 0, self::PDF_LIMIT);
        }

        $this->audit->log('list.exported', "Listado exportado: {$title}", null, ['list' => $list, 'format' => $format], $request->user());

        return TabularDocument::download($format, $title, "{$list}-".now()->format('Ymd'), $columns, $rows, [], $money, $meta);
    }

    /** @return array{0: array<string, string>, 1: list<array<string, string>>, 2: list<string>} */
    private function data(string $list): array
    {
        $map = fn ($query, callable $row) => $query->get()->map(fn ($r) => array_map(fn ($v) => (string) $v, $row($r)))->all();
        $state = fn ($active) => $active ? 'Activo' : 'Inactivo';
        $day = fn ($value) => $value ? date('d/m/Y', strtotime((string) $value)) : '';
        $moment = fn ($value) => date('d/m/Y H:i', strtotime((string) $value));

        switch ($list) {
            case 'clientes':
            case 'proveedores':
                $table = $list === 'clientes' ? 'customers' : 'suppliers';
                $columns = ['doc' => 'Documento', 'name' => 'Nombre', 'phone' => 'Teléfono', 'email' => 'Correo', 'address' => 'Dirección', 'state' => 'Estado'];
                if ($table === 'customers') {
                    $columns['limit'] = 'Límite de crédito';
                }

                return [$columns, $map(DB::table($table)->orderBy('name'), fn ($r) => [
                    'doc' => strtoupper($r->document_type).' '.$r->document_number, 'name' => $r->name, 'phone' => $r->phone, 'email' => $r->email,
                    'address' => $r->address, 'state' => $state($r->is_active), 'limit' => $r->credit_limit ?? '',
                ]), ['limit']];

            case 'productos':
                return [
                    ['sku' => 'Código', 'name' => 'Producto', 'category' => 'Categoría', 'unit' => 'Unidad', 'price' => 'Precio', 'wholesale' => 'Mayorista', 'state' => 'Estado'],
                    $map(DB::table('products as p')->join('units as u', 'u.id', '=', 'p.unit_id')->leftJoin('product_categories as c', 'c.id', '=', 'p.category_id')
                        ->orderBy('p.name')->select('p.*', 'u.code as unit', 'c.name as category'), fn ($r) => [
                            'sku' => $r->sku, 'name' => $r->name, 'category' => $r->category, 'unit' => $r->unit,
                            'price' => $r->sale_price, 'wholesale' => $r->wholesale_price, 'state' => $state($r->is_active),
                        ]),
                    ['price', 'wholesale'],
                ];

            case 'existencias':
                return [
                    ['sku' => 'Código', 'name' => 'Producto', 'warehouse' => 'Almacén', 'quantity' => 'Existencia', 'min' => 'Mínimo'],
                    $map(DB::table('stock_levels as sl')->join('products as p', 'p.id', '=', 'sl.product_id')->join('warehouses as w', 'w.id', '=', 'sl.warehouse_id')
                        ->orderBy('p.name')->orderBy('w.name')->select('p.sku', 'p.name', 'w.name as warehouse', 'sl.quantity', 'p.min_stock'), fn ($r) => [
                            'sku' => $r->sku, 'name' => $r->name, 'warehouse' => $r->warehouse, 'quantity' => (float) $r->quantity, 'min' => (float) $r->min_stock,
                        ]),
                    [],
                ];

            case 'kardex':
                return [
                    ['date' => 'Fecha', 'product' => 'Producto', 'warehouse' => 'Almacén', 'reason' => 'Movimiento', 'quantity' => 'Cantidad', 'balance' => 'Saldo', 'notes' => 'Detalle'],
                    $map(DB::table('stock_movements as m')->join('products as p', 'p.id', '=', 'm.product_id')->join('warehouses as w', 'w.id', '=', 'm.warehouse_id')
                        ->orderByDesc('m.id')->select('m.*', 'p.name as product', 'w.name as warehouse'), fn ($r) => [
                            'date' => $moment($r->created_at), 'product' => $r->product, 'warehouse' => $r->warehouse,
                            'reason' => MovementReason::from($r->reason)->label(), 'quantity' => ($r->direction === 'in' ? '' : '-').(float) $r->quantity,
                            'balance' => (float) $r->balance_after, 'notes' => $r->notes,
                        ]),
                    [],
                ];

            case 'ventas':
                return [
                    ['number' => 'Venta', 'date' => 'Fecha', 'customer' => 'Cliente', 'payment' => 'Pago', 'state' => 'Estado', 'kilos' => 'Kilos', 'total' => 'Total'],
                    $map(DB::table('sales as s')->join('customers as c', 'c.id', '=', 's.customer_id')->orderByDesc('s.id')->select('s.*', 'c.name as customer')->selectRaw('(select coalesce(sum(kilos), 0) from sale_items where sale_id = s.id) as kilos'), fn ($r) => [
                        'number' => $r->number, 'date' => $day($r->sale_date), 'customer' => $r->customer, 'payment' => $r->payment_type === 'credit' ? 'Crédito' : 'Contado',
                        'state' => $r->status === 'annulled' ? 'Anulada' : 'Vigente', 'kilos' => (float) $r->kilos, 'total' => $r->total,
                    ]),
                    ['kilos', 'total'],
                ];

            case 'compras':
                return [
                    ['number' => 'Compra', 'date' => 'Fecha', 'supplier' => 'Proveedor', 'document' => 'Comprobante', 'state' => 'Estado', 'total' => 'Total'],
                    $map(DB::table('purchases as p')->join('suppliers as s', 's.id', '=', 'p.supplier_id')->orderByDesc('p.id')->select('p.*', 's.name as supplier'), fn ($r) => [
                        'number' => $r->number, 'date' => $day($r->purchase_date), 'supplier' => $r->supplier, 'document' => $r->supplier_document,
                        'state' => ['draft' => 'Borrador', 'received' => 'Recibida', 'annulled' => 'Anulada'][$r->status], 'total' => $r->total,
                    ]),
                    ['total'],
                ];

            case 'cobranzas':
                return [
                    ['number' => 'Cobranza', 'date' => 'Fecha', 'customer' => 'Cliente', 'sale' => 'Venta', 'state' => 'Estado', 'amount' => 'Monto'],
                    $map(DB::table('collections as co')->join('customers as c', 'c.id', '=', 'co.customer_id')->join('sales as s', 's.id', '=', 'co.sale_id')
                        ->orderByDesc('co.id')->select('co.*', 'c.name as customer', 's.number as sale'), fn ($r) => [
                            'number' => $r->number, 'date' => $day($r->collection_date), 'customer' => $r->customer, 'sale' => $r->sale,
                            'state' => $r->status === 'annulled' ? 'Anulada' : 'Vigente', 'amount' => $r->amount,
                        ]),
                    ['amount'],
                ];

            case 'cuentas-por-pagar':
                return [
                    ['number' => 'Compra', 'supplier' => 'Proveedor', 'date' => 'Fecha', 'due' => 'Vence', 'total' => 'Total', 'balance' => 'Saldo'],
                    $map(DB::table('purchases as p')->join('suppliers as s', 's.id', '=', 'p.supplier_id')->where('p.status', 'received')->where('p.payment_type', 'credit')
                        ->whereColumn('p.paid_amount', '<', 'p.total')->orderBy('p.due_date')->select('p.*', 's.name as supplier'), fn ($r) => [
                            'number' => $r->number, 'supplier' => $r->supplier, 'date' => $day($r->purchase_date), 'due' => $day($r->due_date),
                            'total' => $r->total, 'balance' => bcsub((string) $r->total, (string) $r->paid_amount, 2),
                        ]),
                    ['total', 'balance'],
                ];

            case 'envases':
                $signed = ContainerMovement::SIGNED_SUM;

                return [
                    ['customer' => 'Cliente', 'product' => 'Envase', 'balance' => 'En poder del cliente'],
                    $map(DB::table('container_movements as m')->join('customers as c', 'c.id', '=', 'm.customer_id')->join('products as p', 'p.id', '=', 'm.product_id')
                        ->groupBy('c.name', 'p.name')->havingRaw("{$signed} > 0")->orderBy('c.name')->selectRaw("c.name as customer, p.name as product, {$signed} as balance"), fn ($r) => (array) $r),
                    [],
                ];

            default:
                return [
                    ['date' => 'Fecha', 'user' => 'Usuario', 'event' => 'Evento', 'description' => 'Descripción', 'ip' => 'IP'],
                    $map(DB::table('activity_logs as a')->leftJoin('users as u', 'u.id', '=', 'a.user_id')->orderByDesc('a.id')->limit(5000)->select('a.*', 'u.name as user'), fn ($r) => [
                        'date' => $moment($r->created_at), 'user' => $r->user, 'event' => $r->event, 'description' => $r->description, 'ip' => $r->ip_address,
                    ]),
                    [],
                ];
        }
    }
}
