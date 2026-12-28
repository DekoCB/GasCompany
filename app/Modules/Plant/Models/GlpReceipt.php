<?php

namespace App\Modules\Plant\Models;

use App\Modules\Suppliers\Models\Supplier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Ingreso (compra) de GLP a granel a los tanques de la planta. */
class GlpReceipt extends Model
{
    public const ACTIVE = 'active';

    public const ANNULLED = 'annulled';

    protected $fillable = ['receipt_date', 'supplier_id', 'guide_number', 'plate', 'kilos_bought', 'kilos_loaded', 'price_per_ton', 'amount', 'notes'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['receipt_date' => 'date', 'kilos_bought' => 'decimal:3', 'kilos_loaded' => 'decimal:3', 'price_per_ton' => 'decimal:2', 'amount' => 'decimal:2'];
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }
}
