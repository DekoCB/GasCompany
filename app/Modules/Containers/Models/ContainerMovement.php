<?php

namespace App\Modules\Containers\Models;

use Illuminate\Database\Eloquent\Model;

class ContainerMovement extends Model
{
    public const LOAN = 'loan';

    public const RETURN = 'return';

    /** Suma con signo: préstamos menos devoluciones (alias de tabla "m"). */
    public const SIGNED_SUM = "sum(case when m.type = 'loan' then m.quantity else -1 * m.quantity end)";

    protected $fillable = ['customer_id', 'product_id', 'type', 'quantity', 'movement_date', 'notes'];

    /** Balones que el cliente tiene en su poder de un producto. */
    public static function balance(int $customerId, int $productId): int
    {
        $totals = static::query()->where('customer_id', $customerId)->where('product_id', $productId)
            ->groupBy('type')->selectRaw('type, sum(quantity) as q')->pluck('q', 'type');

        return (int) ($totals[self::LOAN] ?? 0) - (int) ($totals[self::RETURN] ?? 0);
    }
}
