<?php

namespace App\Modules\Inventory\Models;

use App\Models\User;
use App\Modules\Inventory\Enums\MovementReason;
use App\Modules\Products\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Movimiento de kardex. INMUTABLE: los errores se corrigen con un movimiento
 * compensatorio (campo reverses_id), nunca editando ni borrando.
 */
class StockMovement extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'warehouse_id', 'product_id', 'direction', 'reason', 'quantity', 'balance_after',
        'unit_cost', 'reference_type', 'reference_id', 'reverses_id', 'notes', 'user_id',
    ];

    /** @return array<string, mixed> */
    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'balance_after' => 'decimal:3',
            'unit_cost' => 'decimal:4',
            'reason' => MovementReason::class,
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new LogicException('Los movimientos de inventario no se pueden modificar.');
        });

        static::deleting(function (): never {
            throw new LogicException('Los movimientos de inventario no se pueden eliminar.');
        });
    }

    /** @return BelongsTo<Warehouse, $this> */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
