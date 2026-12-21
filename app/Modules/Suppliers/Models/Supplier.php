<?php

namespace App\Modules\Suppliers\Models;

use Illuminate\Database\Eloquent\Model;

class Supplier extends Model
{
    protected $fillable = [
        'document_type', 'document_number', 'name', 'trade_name', 'address',
        'phone', 'email', 'contact_name', 'notes',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
