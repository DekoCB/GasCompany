<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StockTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('inventory.create') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $warehouse = Rule::exists('warehouses', 'id')->where('is_active', true);

        return [
            'from_warehouse_id' => ['required', 'integer', $warehouse],
            'to_warehouse_id' => ['required', 'integer', $warehouse, 'different:from_warehouse_id'],
            'product_id' => ['required', 'integer', Rule::exists('products', 'id')->where('is_active', true)->where('is_inventoried', true)],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:999999999999.999', 'decimal:0,3'],
            'notes' => ['nullable', 'string', 'max:300'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'from_warehouse_id' => 'almacén de origen', 'to_warehouse_id' => 'almacén de destino',
            'product_id' => 'producto', 'quantity' => 'cantidad', 'notes' => 'observaciones',
        ];
    }
}
