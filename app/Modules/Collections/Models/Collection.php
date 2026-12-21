<?php

namespace App\Modules\Collections\Models;

use App\Models\User;
use App\Modules\Customers\Models\Customer;
use App\Modules\Sales\Models\Sale;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Collection extends Model
{
    public const ACTIVE = 'active';

    public const ANNULLED = 'annulled';

    public const METHODS = ['cash' => 'Efectivo', 'transfer' => 'Transferencia', 'deposit' => 'Depósito', 'other' => 'Otro'];

    protected $fillable = ['collection_date', 'method', 'reference', 'notes'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['collection_date' => 'date', 'amount' => 'decimal:2', 'annulled_at' => 'datetime'];
    }

    /** @return BelongsTo<Sale, $this> */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<CollectionAllocation, $this> */
    public function allocations(): HasMany
    {
        return $this->hasMany(CollectionAllocation::class);
    }
}
