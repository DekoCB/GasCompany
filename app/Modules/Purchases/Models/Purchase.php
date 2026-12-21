<?php

namespace App\Modules\Purchases\Models;

use App\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Suppliers\Models\Supplier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Purchase extends Model
{
    public const DRAFT = 'draft';

    public const RECEIVED = 'received';

    public const ANNULLED = 'annulled';

    protected $fillable = ['supplier_id', 'warehouse_id', 'purchase_date', 'supplier_document', 'payment_type', 'due_date', 'notes'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'purchase_date' => 'date',
            'due_date' => 'date',
            'paid_amount' => 'decimal:2',
            'total' => 'decimal:2',
            'received_at' => 'datetime',
            'annulled_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** @return BelongsTo<Warehouse, $this> */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<PurchaseItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(PurchaseItem::class);
    }
}
