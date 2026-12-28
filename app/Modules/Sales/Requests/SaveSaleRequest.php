<?php

declare(strict_types=1);

namespace App\Modules\Sales\Requests;

use App\Models\SystemParameter;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('sales.create') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $maxInstallments = (int) SystemParameter::value('credit.max_installments', 12);

        return [
            'customer_id' => ['required', 'integer', Rule::exists('customers', 'id')->where('is_active', true)],
            'warehouse_id' => ['required', 'integer', Rule::exists('warehouses', 'id')->where('is_active', true)],
            'number' => ['nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9\-\/\.]+$/', Rule::unique('sales', 'number')],
            'sale_date' => ['required', 'date', 'before_or_equal:today'],
            'payment_type' => ['required', Rule::in(['cash', 'credit'])],
            'installments' => ['exclude_unless:payment_type,credit', 'required', 'integer', 'min:1', 'max:'.$maxInstallments],
            'interval_days' => ['exclude_unless:payment_type,credit', 'required', 'integer', 'min:1', 'max:365'],
            'limit_override' => ['sometimes', 'boolean'],
            'plate' => ['nullable', 'string', 'max:15'],
            'pay_cash' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99', 'decimal:0,2'],
            'pay_bank' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99', 'decimal:0,2'],
            'pay_fise' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99', 'decimal:0,2'],
            'bank' => ['nullable', 'string', 'max:20'],
            'notes' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.product_id' => ['required', 'integer', 'distinct', Rule::exists('products', 'id')->where('is_active', true)],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:999999999999.999', 'decimal:0,3'],
            'items.*.empties_in' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'items.*.empties_sold' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'items.*.loaned' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0', 'max:999999999999.99', 'decimal:0,2'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'number' => 'número de comprobante', 'customer_id' => 'cliente', 'warehouse_id' => 'almacén', 'sale_date' => 'fecha',
            'payment_type' => 'forma de pago', 'installments' => 'número de cuotas', 'interval_days' => 'días entre cuotas',
            'plate' => 'placa', 'pay_cash' => 'efectivo', 'pay_bank' => 'depósito/transferencia', 'pay_fise' => 'vales FISE', 'notes' => 'observaciones', 'items' => 'detalle', 'items.*.product_id' => 'producto',
            'items.*.quantity' => 'cantidad', 'items.*.unit_price' => 'precio unitario',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'number.regex' => 'Usa solo letras, números, guion, barra o punto.',
            'number.unique' => 'Ese número de comprobante ya está en uso.',
            'items.required' => 'Agrega al menos un producto.',
            'items.min' => 'Agrega al menos un producto.',
            'items.*.product_id.distinct' => 'Un producto no puede repetirse en la misma venta.',
        ];
    }
}
