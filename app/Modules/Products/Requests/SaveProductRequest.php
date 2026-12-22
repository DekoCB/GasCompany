<?php

declare(strict_types=1);

namespace App\Modules\Products\Requests;

use App\Modules\Products\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        $action = $this->route('product') === null ? 'create' : 'edit';

        return $this->user()?->can("products.{$action}") ?? false;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('sku'))) {
            $this->merge(['sku' => strtoupper(trim($this->input('sku')))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $id = $this->route('product')?->getKey();

        return [
            'sku' => ['required', 'string', 'max:40', 'regex:/^[A-Z0-9._\-]+$/', Rule::unique(Product::class, 'sku')->ignore($id)],
            'name' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:2000'],
            'category_id' => ['nullable', 'integer', Rule::exists('product_categories', 'id')],
            'unit_id' => ['required', 'integer', Rule::exists('units', 'id')],
            'sale_price' => ['required', 'numeric', 'min:0', 'max:999999999999.99'],
            'wholesale_price' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'weight_kg' => ['nullable', 'numeric', 'min:0', 'max:9999999.999', 'decimal:0,3'],
            'is_inventoried' => ['required', 'boolean'],
            'min_stock' => ['required', 'numeric', 'min:0', 'max:999999999999.999'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'sku' => 'código',
            'name' => 'nombre',
            'description' => 'descripción',
            'category_id' => 'categoría',
            'unit_id' => 'unidad',
            'sale_price' => 'precio de venta',
            'wholesale_price' => 'precio mayorista',
            'weight_kg' => 'peso por unidad',
            'is_inventoried' => 'control de inventario',
            'min_stock' => 'stock mínimo',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['sku.regex' => 'El código solo admite letras, números, punto, guion y guion bajo.'];
    }
}
