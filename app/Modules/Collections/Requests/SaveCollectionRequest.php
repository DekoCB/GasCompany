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
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999999.99', 'decimal:0,2'],
            'method' => ['required', Rule::in(array_keys(Collection::METHODS))],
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
            'sale_id' => 'venta', 'collection_date' => 'fecha', 'amount' => 'monto',
            'method' => 'medio de pago', 'reference' => 'referencia', 'notes' => 'observaciones',
        ];
    }
}
