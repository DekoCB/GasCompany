<?php

declare(strict_types=1);

namespace App\Modules\Purchases\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SavePurchaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        $action = $this->route('purchase') === null ? 'create' : 'edit';

        return $this->user()?->can("purchases.{$action}") ?? false;
    }

    protected function prepareForValidation(): void
    {
        $credit = $this->input('payment_type') === 'credit';
        $this->merge(['payment_type' => $credit ? 'credit' : 'cash', 'due_date' => $credit ? $this->input('due_date') : null]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'supplier_id' => ['required', 'integer', Rule::exists('suppliers', 'id')->where('is_active', true)],
            'warehouse_id' => ['required', 'integer', Rule::exists('warehouses', 'id')->where('is_active', true)],
            'purchase_date' => ['required', 'date', 'before_or_equal:today'],
            'supplier_document' => ['nullable', 'string', 'max:40'],
            'payment_type' => ['required', Rule::in(['cash', 'credit'])],
            'due_date' => ['nullable', 'required_if:payment_type,credit', 'date', 'after_or_equal:purchase_date'],
            'notes' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.product_id' => [
                'required', 'integer', 'distinct',
                Rule::exists('products', 'id')->where('is_active', true)->where('is_inventoried', true),
            ],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:999999999999.999', 'decimal:0,3'],
            'items.*.unit_cost' => ['required', 'numeric', 'min:0', 'max:999999999999.9999', 'decimal:0,4'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'supplier_id' => 'proveedor', 'warehouse_id' => 'almacén', 'purchase_date' => 'fecha',
            'supplier_document' => 'comprobante del proveedor', 'payment_type' => 'forma de pago', 'due_date' => 'fecha de vencimiento', 'notes' => 'observaciones',
            'items' => 'detalle', 'items.*.product_id' => 'producto',
            'items.*.quantity' => 'cantidad', 'items.*.unit_cost' => 'costo unitario',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.required' => 'Agrega al menos un producto.',
            'items.min' => 'Agrega al menos un producto.',
            'items.*.product_id.distinct' => 'Un producto no puede repetirse en la misma compra.',
        ];
    }
}
