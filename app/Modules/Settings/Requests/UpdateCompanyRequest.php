<?php

declare(strict_types=1);

namespace App\Modules\Settings\Requests;

use App\Shared\Rules\Ruc;
use Illuminate\Foundation\Http\FormRequest;

class UpdateCompanyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('settings.configure') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'ruc' => ['nullable', 'string', new Ruc],
            'legal_name' => ['required', 'string', 'max:200'],
            'trade_name' => ['nullable', 'string', 'max:200'],
            'fiscal_address' => ['nullable', 'string', 'max:300'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email:rfc', 'max:150'],
            'website' => ['nullable', 'string', 'max:150'],
            'currency' => ['required', 'string', 'size:3', 'in:PEN,USD'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'ruc' => 'RUC',
            'legal_name' => 'razón social',
            'trade_name' => 'nombre comercial',
            'fiscal_address' => 'dirección fiscal',
            'phone' => 'teléfono',
            'email' => 'correo electrónico',
            'website' => 'sitio web',
            'currency' => 'moneda',
        ];
    }
}
