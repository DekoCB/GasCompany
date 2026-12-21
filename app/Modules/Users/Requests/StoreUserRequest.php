<?php

declare(strict_types=1);

namespace App\Modules\Users\Requests;

use App\Models\User;
use App\Shared\Enums\RoleName;
use App\Shared\Rules\LoginName;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('users.create') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'string', 'max:150', new LoginName, Rule::unique(User::class, 'email')],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+\-\s()]{6,20}$/'],
            'password' => ['required', 'confirmed', Password::defaults()],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['string', Rule::in(RoleName::values())],
        ];
    }

    /**
     * Solo un superadministrador puede otorgar el rol de superadministrador.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $roles = (array) $this->input('roles', []);

                if (in_array(RoleName::Superadmin->value, $roles, true) && ! $this->user()?->isSuperadmin()) {
                    $validator->errors()->add('roles', 'Solo un superadministrador puede asignar ese rol.');
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nombre',
            'email' => 'usuario o correo',
            'phone' => 'teléfono',
            'password' => 'contraseña',
            'roles' => 'roles',
        ];
    }
}
