<?php

declare(strict_types=1);

namespace App\Modules\Orders\Services;

use App\Models\User;
use App\Modules\CashRegister\Services\CashService;
use App\Modules\Customers\Models\Customer;
use App\Modules\Orders\Models\Order;
use App\Modules\Products\Models\Product;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Services\SaleService;
use App\Shared\Services\AuditLogger;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Pedidos: almacén los arma (sin precios, se toman de la lista del cliente) y caja los cobra.
 * Cobrar un pedido registra una venta al contado con los mismos servicios de Ventas
 * (descuenta stock y entra al efectivo del turno de caja abierto).
 */
class OrderService
{
    public function __construct(
        private readonly SaleService $sales,
        private readonly CashService $cash,
        private readonly AuditLogger $audit,
    ) {}

    /** @param array{customer_id: int|string, warehouse_id: int|string, notes?: string|null, items: list<array{product_id: int|string, quantity: int|float|string}>} $data */
    public function create(array $data, User $actor): Order
    {
        return DB::transaction(function () use ($data, $actor) {
            $customer = Customer::query()->findOrFail($data['customer_id']);
            if (! $customer->is_active) {
                throw new DomainException('El cliente está inactivo.');
            }

            $products = Product::query()->whereIn('id', array_column($data['items'], 'product_id'))->get()->keyBy('id');
            $lines = [];
            $total = '0';
            foreach ($data['items'] as $item) {
                $product = $products[(int) $item['product_id']] ?? null;
                if (! $product || ! $product->is_active) {
                    throw new DomainException('Hay un producto inactivo o inexistente en el pedido.');
                }
                $price = (string) ($customer->price_tier === 'wholesale' && $product->wholesale_price !== null ? $product->wholesale_price : $product->sale_price);
                $quantity = (string) $item['quantity'];
                $lineTotal = bcadd(bcmul($quantity, $price, 6), '0.005', 2);
                $total = bcadd($total, $lineTotal, 2);
                $lines[] = ['product_id' => $product->id, 'quantity' => $quantity, 'unit_price' => $price, 'line_total' => $lineTotal];
            }
            if (bccomp($total, '0', 2) <= 0) {
                throw new DomainException('El total del pedido debe ser mayor que cero.');
            }

            $order = new Order(['customer_id' => $customer->id, 'warehouse_id' => $data['warehouse_id'], 'notes' => $data['notes'] ?? null]);
            $order->forceFill(['number' => 'TMP-'.Str::random(12), 'status' => Order::PENDING, 'total' => $total, 'created_by' => $actor->id])->save();
            $order->forceFill(['number' => sprintf('P-%06d', $order->id)])->save();
            foreach ($lines as $line) {
                $order->items()->create($line);
            }

            $this->audit->log('order.created', "Pedido {$order->number} creado", $order, ['total' => $total], $actor);

            return $order;
        });
    }

    /** Cobra el pedido en caja: genera la venta al contado y lo marca como cobrado. */
    public function charge(Order $order, User $actor): Sale
    {
        return DB::transaction(function () use ($order, $actor) {
            $locked = Order::query()->lockForUpdate()->with('items')->findOrFail($order->id);
            if ($locked->status !== Order::PENDING) {
                throw new DomainException('El pedido ya no está pendiente de cobro.');
            }
            if (! $this->cash->current()) {
                throw new DomainException('Abre la caja para poder cobrar pedidos.');
            }

            $sale = $this->sales->create([
                'customer_id' => $locked->customer_id,
                'warehouse_id' => $locked->warehouse_id,
                'sale_date' => now()->toDateString(),
                'payment_type' => Sale::CASH,
                'notes' => trim("Pedido {$locked->number}".($locked->notes ? ' · '.$locked->notes : '')),
                'items' => $locked->items->map(fn ($i) => [
                    'product_id' => $i->product_id, 'quantity' => (string) $i->quantity, 'unit_price' => (string) $i->unit_price,
                ])->all(),
            ], $actor);

            $locked->forceFill([
                'status' => Order::CHARGED, 'sale_id' => $sale->id, 'charged_by' => $actor->id, 'charged_at' => now(),
            ])->save();
            $this->audit->log('order.charged', "Pedido {$locked->number} cobrado (venta {$sale->number})", $locked, ['sale' => $sale->number, 'total' => (string) $sale->total], $actor);

            return $sale;
        });
    }

    public function cancel(Order $order, string $reason, User $actor): Order
    {
        return DB::transaction(function () use ($order, $reason, $actor) {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            if ($locked->status !== Order::PENDING) {
                throw new DomainException('Solo se pueden anular pedidos pendientes.');
            }
            $locked->forceFill([
                'status' => Order::CANCELLED, 'cancelled_by' => $actor->id, 'cancelled_at' => now(), 'cancel_reason' => $reason,
            ])->save();
            $this->audit->log('order.cancelled', "Pedido {$locked->number} anulado", $locked, ['reason' => $reason], $actor);

            return $locked;
        });
    }
}
