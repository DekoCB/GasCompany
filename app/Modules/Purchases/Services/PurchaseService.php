<?php

declare(strict_types=1);

namespace App\Modules\Purchases\Services;

use App\Models\User;
use App\Modules\Inventory\Enums\MovementReason;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Purchases\Models\Purchase;
use App\Shared\Services\AuditLogger;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PurchaseService
{
    public function __construct(private readonly StockService $stock, private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $data  Datos validados (cabecera + items).
     */
    public function create(array $data, User $actor): Purchase
    {
        return DB::transaction(function () use ($data, $actor) {
            $purchase = new Purchase(collect($data)->except('items')->all());
            $purchase->forceFill([
                'number' => 'TMP-'.Str::random(12), // se reemplaza abajo con el correlativo
                'status' => Purchase::DRAFT,
                'created_by' => $actor->id,
            ])->save();

            $purchase->forceFill(['number' => sprintf('C-%06d', $purchase->id)])->save();
            $this->syncItems($purchase, $data['items']);

            $this->audit->log('purchase.created', "Compra {$purchase->number} creada", $purchase, ['total' => (string) $purchase->total], $actor);

            return $purchase;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Purchase $purchase, array $data, User $actor): Purchase
    {
        return DB::transaction(function () use ($purchase, $data, $actor) {
            $locked = Purchase::query()->lockForUpdate()->findOrFail($purchase->id);
            $this->assertDraft($locked, 'Solo se pueden editar compras en borrador.');

            $locked->fill(collect($data)->except('items')->all())->save();
            $this->syncItems($locked, $data['items']);

            $this->audit->log('purchase.updated', "Compra {$locked->number} actualizada", $locked, ['total' => (string) $locked->total], $actor);

            return $locked;
        });
    }

    /**
     * Confirma la recepción: ingresa el stock al almacén (una sola vez).
     */
    public function receive(Purchase $purchase, User $actor): Purchase
    {
        return DB::transaction(function () use ($purchase, $actor) {
            $locked = Purchase::query()->lockForUpdate()->findOrFail($purchase->id);
            $this->assertDraft($locked, 'La compra ya fue recibida o anulada.');

            $items = $locked->items()->orderBy('product_id')->get(); // orden fijo: evita interbloqueos
            if ($items->isEmpty()) {
                throw new DomainException('La compra no tiene productos.');
            }

            foreach ($items as $item) {
                $this->stock->move(
                    $locked->warehouse_id, $item->product_id, 'in', MovementReason::Purchase,
                    (string) $item->quantity, (string) $item->unit_cost,
                    reference: $locked, notes: "Compra {$locked->number}", user: $actor,
                );
            }

            $locked->forceFill(['status' => Purchase::RECEIVED, 'received_by' => $actor->id, 'received_at' => now()])->save();

            $this->audit->log('purchase.received', "Compra {$locked->number} recibida", $locked, ['items' => $items->count()], $actor);

            return $locked;
        });
    }

    /**
     * Anula la compra. Si ya había ingresado stock, lo compensa con movimientos
     * de salida (falla si ya no hay stock suficiente, salvo que se permita negativo).
     */
    public function annul(Purchase $purchase, string $reason, User $actor): Purchase
    {
        return DB::transaction(function () use ($purchase, $reason, $actor) {
            $locked = Purchase::query()->lockForUpdate()->findOrFail($purchase->id);

            if ($locked->status === Purchase::ANNULLED) {
                throw new DomainException('La compra ya está anulada.');
            }

            if (bccomp((string) $locked->paid_amount, '0', 2) > 0) {
                throw new DomainException('La compra tiene pagos registrados; anula primero los pagos.');
            }

            if ($locked->status === Purchase::RECEIVED) {
                $movements = StockMovement::query()
                    ->where('reference_type', $locked->getMorphClass())
                    ->where('reference_id', $locked->id)
                    ->where('reason', MovementReason::Purchase->value)
                    ->orderBy('product_id')
                    ->get();

                foreach ($movements as $movement) {
                    $this->stock->reverse($movement, MovementReason::PurchaseAnnulment, "Anulación compra {$locked->number}: {$reason}", $actor);
                }
            }

            $locked->forceFill([
                'status' => Purchase::ANNULLED, 'annulled_by' => $actor->id,
                'annulled_at' => now(), 'annul_reason' => $reason,
            ])->save();

            $this->audit->log('purchase.annulled', "Compra {$locked->number} anulada", $locked, ['reason' => $reason], $actor);

            return $locked;
        });
    }

    /**
     * @param  list<array{product_id: int|string, quantity: int|float|string, unit_cost: int|float|string}>  $items
     */
    private function syncItems(Purchase $purchase, array $items): void
    {
        $purchase->items()->delete();

        $total = '0';
        foreach ($items as $item) {
            $lineTotal = $this->round2(bcmul((string) $item['quantity'], (string) $item['unit_cost'], 7));
            $total = bcadd($total, $lineTotal, 2);

            $purchase->items()->create([
                'product_id' => (int) $item['product_id'],
                'quantity' => (string) $item['quantity'],
                'unit_cost' => (string) $item['unit_cost'],
                'line_total' => $lineTotal,
            ]);
        }

        $purchase->forceFill(['total' => $total])->save();
    }

    private function assertDraft(Purchase $purchase, string $message): void
    {
        if ($purchase->status !== Purchase::DRAFT) {
            throw new DomainException($message);
        }
    }

    /** Redondeo comercial (mitad hacia arriba) a 2 decimales para valores no negativos. */
    private function round2(string $value): string
    {
        return bcadd($value, '0.005', 2);
    }
}
