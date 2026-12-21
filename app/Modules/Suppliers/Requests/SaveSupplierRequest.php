<?php

declare(strict_types=1);

namespace App\Modules\Suppliers\Requests;

use App\Shared\Http\PartyRequest;

class SaveSupplierRequest extends PartyRequest
{
    protected function table(): string
    {
        return 'suppliers';
    }

    protected function permissionModule(): string
    {
        return 'suppliers';
    }

    protected function routeKey(): string
    {
        return 'supplier';
    }
}
