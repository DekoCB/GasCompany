<?php

namespace App\Modules\Products\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Product extends Model
{
    protected $fillable = [
        'sku', 'name', 'description', 'category_id', 'unit_id',
        'sale_price', 'wholesale_price', 'is_inventoried', 'min_stock', 'weight_kg',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'sale_price' => 'decimal:2',
            'wholesale_price' => 'decimal:2',
            'min_stock' => 'decimal:3',
            'weight_kg' => 'decimal:3',
            'is_inventoried' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<ProductCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'category_id');
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
