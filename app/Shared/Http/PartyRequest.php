<?php

declare(strict_types=1);

namespace App\Shared\Http;

use App\Shared\Enums\DocumentType;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Base de validación para entidades con documento de identidad
 * (clientes y proveedores).
 */
abstract class PartyRequest extends FormRequest
{
    /** Tabla donde se valida la unicidad (document_type + document_number). */
    abstract protected function table(): string;

    /** Prefijo de permiso, p. ej. "customers". */
    abstract protected function permissionModule(): string;

    /** Nombre del parámetro de ruta que contiene el registro editado. */
    abstract protected function routeKey(): string;

    public function authorize(): bool
    {
        $action = $this->route($this->routeKey()) === null ? 'create' : 'edit';

        return $this->user()?->can($this->permissionModule().'.'.$action) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $number = $this->input('document_number');

        if (is_string($number)) {
            $this->merge(['document_number' => strtoupper(preg_replace('/\s+/', '', $number) ?? '')]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $id = $this->route($this->routeKey())?->getKey();

        return [
            'document_type' => ['required', Rule::in(DocumentType::values())],
            'document_number' => [
                'required', 'string', 'max:20',
                Rule::unique($this->table())
                    ->where('document_type', $this->input('document_type'))
                    ->ignore($id),
            ],
            'name' => ['required', 'string', 'max:200'],
            'trade_name' => ['nullable', 'string', 'max:200'],
            'address' => ['nullable', 'string', 'max:300'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+\-\s()]{6,30}$/'],
            'email' => ['nullable', 'string', 'email:rfc', 'max:150'],
            'contact_name' => ['nullable', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:2000'],
            ...$this->extraRules(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function extraRules(): array
    {
        return [];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $type = DocumentType::tryFrom((string) $this->input('document_type'));
                $number = (string) $this->input('document_number');

                if ($type !== null && $number !== '' && ! $validator->errors()->has('document_number')) {
                    $error = $type->validate($number);
                    if ($error !== null) {
                        $validator->errors()->add('document_number', $error);
                    }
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
            'document_type' => 'tipo de documento',
            'document_number' => 'número de documento',
            'name' => 'nombre o razón social',
            'trade_name' => 'nombre comercial',
            'address' => 'dirección',
            'phone' => 'teléfono',
            'email' => 'correo',
            'contact_name' => 'contacto',
            'notes' => 'observaciones',
        ];
    }
}
