<?php

namespace App\Modules\Customers\Models;

use Illuminate\Database\Eloquent\Model;

class Customer extends Model
{
    protected $fillable = [
        'document_type', 'document_number', 'name', 'trade_name', 'address',
        'phone', 'email', 'contact_name', 'credit_limit', 'price_tier', 'price_per_kg', 'notes',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['credit_limit' => 'decimal:2', 'is_active' => 'boolean'];
    }
}
