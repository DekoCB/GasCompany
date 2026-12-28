<?php

declare(strict_types=1);

namespace App\Modules\Customers\Requests;

use App\Shared\Http\PartyRequest;

class SaveCustomerRequest extends PartyRequest
{
    protected function table(): string
    {
        return 'customers';
    }

    protected function permissionModule(): string
    {
        return 'customers';
    }

    protected function routeKey(): string
    {
        return 'customer';
    }

    protected function extraRules(): array
    {
        return [
            'credit_limit' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'price_tier' => ['nullable', 'in:retail,wholesale'],
            'price_per_kg' => ['nullable', 'numeric', 'min:0', 'max:9999'],
        ];
    }
}
