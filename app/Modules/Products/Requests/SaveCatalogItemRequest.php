<?php

declare(strict_types=1);

namespace App\Modules\Products\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Valida categorías y unidades (se distingue por el parámetro de ruta).
 */
class SaveCatalogItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('products.edit') ?? false;
    }

    protected function prepareForValidation(): void
    {
        if ($this->isUnit() && is_string($this->input('code'))) {
            $this->merge(['code' => strtoupper(trim($this->input('code')))]);
        }
    }

    private function isUnit(): bool
    {
        return str_contains((string) $this->path(), 'unidades');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        if ($this->isUnit()) {
            $id = $this->route('unit')?->getKey();

            return [
                'code' => ['required', 'string', 'max:10', 'regex:/^[A-Z0-9]+$/', Rule::unique('units', 'code')->ignore($id)],
                'name' => ['required', 'string', 'max:60'],
            ];
        }

        $id = $this->route('category')?->getKey();

        return ['name' => ['required', 'string', 'max:120', Rule::unique('product_categories', 'name')->ignore($id)]];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['code' => 'código', 'name' => 'nombre'];
    }
}
