<?php

declare(strict_types=1);

namespace App\Modules\Users\Requests;

use App\Shared\Support\ModuleRegistry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRolePermissionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('roles.configure') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'permissions' => ['present', 'array'],
            // Solo permisos del catálogo oficial: nunca nombres arbitrarios del cliente.
            'permissions.*' => ['string', Rule::in(ModuleRegistry::permissionNames())],
        ];
    }
}
