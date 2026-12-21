<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Services;

use App\Models\SystemParameter;
use App\Models\User;
use App\Modules\Inventory\Enums\MovementReason;
use App\Modules\Inventory\Models\StockLevel;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Products\Models\Product;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * ÚNICO punto que modifica existencias. Cada cambio:
 *  - ocurre dentro de una transacción,
 *  - bloquea la fila del saldo (lockForUpdate) para evitar carreras,
 *  - deja un movimiento inmutable en el kardex,
 *  - respeta "no stock negativo" salvo que el parámetro lo permita.
 * Las cantidades se calculan con bcmath (nunca con float).
 */
class StockService
{
    private const SCALE = 3;

    /**
     * @param  'in'|'out'  $direction
     */
    public function move(
        int $warehouseId,
        int $productId,
        string $direction,
        MovementReason $reason,
        string $quantity,
        ?string $unitCost = null,
        ?Model $reference = null,
        ?int $reversesId = null,
        ?string $notes = null,
        ?User $user = null,
    ): StockMovement {
        if (! in_array($direction, ['in', 'out'], true)) {
            throw new DomainException('Dirección de movimiento inválida.');
        }

        if (! is_numeric($quantity) || bccomp($quantity, '0', self::SCALE) <= 0) {
            throw new DomainException('La cantidad debe ser mayor que cero.');
        }

        return DB::transaction(function () use ($warehouseId, $productId, $direction, $reason, $quantity, $unitCost, $reference, $reversesId, $notes, $user) {
            $product = Product::query()->findOrFail($productId);

            if (! $product->is_inventoried) {
                throw new DomainException("«{$product->name}» no maneja control de inventario.");
            }

            // Garantiza que la fila exista y luego la bloquea.
            StockLevel::query()->firstOrCreate(
                ['warehouse_id' => $warehouseId, 'product_id' => $productId],
                ['quantity' => 0],
            );

            $level = StockLevel::query()
                ->where('warehouse_id', $warehouseId)
                ->where('product_id', $productId)
                ->lockForUpdate()
                ->firstOrFail();

            $current = (string) $level->quantity;
            $balance = $direction === 'in'
                ? bcadd($current, $quantity, self::SCALE)
                : bcsub($current, $quantity, self::SCALE);

            if (bccomp($balance, '0', self::SCALE) < 0 && ! $this->allowsNegativeStock()) {
                throw new InsufficientStockException(
                    "Stock insuficiente de «{$product->name}»: disponible {$current}, requerido {$quantity}.",
                );
            }

            $level->forceFill(['quantity' => $balance])->save();

            return StockMovement::query()->create([
                'warehouse_id' => $warehouseId,
                'product_id' => $productId,
                'direction' => $direction,
                'reason' => $reason,
                'quantity' => $quantity,
                'balance_after' => $balance,
                'unit_cost' => $unitCost,
                'reference_type' => $reference?->getMorphClass(),
                'reference_id' => $reference?->getKey(),
                'reverses_id' => $reversesId,
                'notes' => $notes,
                'user_id' => $user?->getKey(),
            ]);
        });
    }

    /**
     * Compensa un movimiento con otro de sentido contrario. Un movimiento solo
     * puede revertirse una vez, y un movimiento de reversión no se revierte.
     */
    public function reverse(StockMovement $movement, MovementReason $reason, ?string $notes = null, ?User $user = null): StockMovement
    {
        return DB::transaction(function () use ($movement, $reason, $notes, $user) {
            $original = StockMovement::query()->lockForUpdate()->findOrFail($movement->getKey());

            if ($original->reverses_id !== null) {
                throw new DomainException('Un movimiento de reversión no se puede revertir.');
            }

            if (StockMovement::query()->where('reverses_id', $original->id)->exists()) {
                throw new DomainException('El movimiento ya fue revertido.');
            }

            return $this->move(
                warehouseId: $original->warehouse_id,
                productId: $original->product_id,
                direction: $original->direction === 'in' ? 'out' : 'in',
                reason: $reason,
                quantity: (string) $original->quantity,
                unitCost: $original->unit_cost === null ? null : (string) $original->unit_cost,
                reference: null,
                reversesId: $original->id,
                notes: $notes,
                user: $user,
            );
        });
    }

    /**
     * Transferencia entre almacenes: salida + ingreso en una sola transacción.
     *
     * @return array{out: StockMovement, in: StockMovement}
     */
    public function transfer(int $fromWarehouseId, int $toWarehouseId, int $productId, string $quantity, ?string $notes, ?User $user): array
    {
        if ($fromWarehouseId === $toWarehouseId) {
            throw new DomainException('El almacén de origen y el de destino deben ser distintos.');
        }

        return DB::transaction(function () use ($fromWarehouseId, $toWarehouseId, $productId, $quantity, $notes, $user) {
            $out = $this->move($fromWarehouseId, $productId, 'out', MovementReason::TransferOut, $quantity, notes: $notes, user: $user);

            $in = $this->move(
                $toWarehouseId, $productId, 'in', MovementReason::TransferIn, $quantity,
                reference: $out, notes: $notes, user: $user,
            );

            return ['out' => $out, 'in' => $in];
        });
    }

    public function allowsNegativeStock(): bool
    {
        return (bool) SystemParameter::value('inventory.allow_negative_stock', false);
    }
}
