<?php

namespace App\Modules\Payables\Models;

use App\Modules\Purchases\Models\Purchase;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierPayment extends Model
{
    public const ACTIVE = 'active';

    public const ANNULLED = 'annulled';

    public const METHODS = ['cash' => 'Efectivo', 'transfer' => 'Transferencia', 'deposit' => 'Depósito', 'other' => 'Otro'];

    protected $fillable = ['payment_date', 'amount', 'method', 'reference'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['payment_date' => 'date', 'amount' => 'decimal:2', 'annulled_at' => 'datetime'];
    }

    /** @return BelongsTo<Purchase, $this> */
    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }
}
