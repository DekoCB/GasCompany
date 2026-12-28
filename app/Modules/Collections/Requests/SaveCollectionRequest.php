<?php

declare(strict_types=1);

namespace App\Modules\Collections\Requests;

use App\Modules\Collections\Models\Collection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveCollectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('collections.create') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'sale_id' => ['required', 'integer', Rule::exists('sales', 'id')],
            'collection_date' => ['required', 'date', 'before_or_equal:today'],
            'number' => ['nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9\-\/\.]+$/', Rule::unique('collections', 'number')],
            'amount' => ['nullable', 'numeric', 'gt:0', 'max:999999999999.99', 'decimal:0,2'],
            'cash_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99', 'decimal:0,2'],
            'bank_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99', 'decimal:0,2'],
            'fise_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99', 'decimal:0,2'],
            'bank' => ['nullable', 'string', 'max:20'],
            'method' => ['nullable', Rule::in(array_keys(Collection::METHODS))],
            'reference' => ['nullable', 'string', 'max:60'],
            'notes' => ['nullable', 'string', 'max:300'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'sale_id' => 'venta', 'collection_date' => 'fecha', 'number' => 'número de comprobante de caja', 'cash_amount' => 'efectivo', 'bank_amount' => 'depósito/transferencia', 'fise_amount' => 'vales FISE', 'amount' => 'monto',
            'method' => 'medio de pago', 'reference' => 'referencia', 'notes' => 'observaciones',
        ];
    }
}
