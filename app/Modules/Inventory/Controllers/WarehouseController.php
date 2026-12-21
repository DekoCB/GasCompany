<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Models\StockLevel;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Requests\SaveWarehouseRequest;
use App\Shared\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class WarehouseController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(): Response
    {
        return Inertia::render('Inventory/Warehouses', [
            'warehouses' => Warehouse::query()->orderBy('code')->get(['id', 'code', 'name', 'address', 'is_active']),
        ]);
    }

    public function store(SaveWarehouseRequest $request): RedirectResponse
    {
        $warehouse = new Warehouse($request->validated());
        $warehouse->save();
        $this->audit->log('warehouse.created', "Almacén {$warehouse->code} creado", $warehouse);

        return back()->with('success', 'Almacén creado.');
    }

    public function update(SaveWarehouseRequest $request, Warehouse $warehouse): RedirectResponse
    {
        $warehouse->fill($request->validated());
        $changed = array_keys($warehouse->getDirty());
        $warehouse->save();
        $this->audit->log('warehouse.updated', "Almacén {$warehouse->code} actualizado", $warehouse, ['fields' => $changed]);

        return back()->with('success', 'Almacén actualizado.');
    }

    public function toggleActive(Warehouse $warehouse): RedirectResponse
    {
        // No se puede desactivar un almacén que aún tiene existencias.
        if ($warehouse->is_active && StockLevel::query()->where('warehouse_id', $warehouse->id)->where('quantity', '>', 0)->exists()) {
            throw ValidationException::withMessages(['warehouse' => 'El almacén aún tiene existencias; transfiérelas antes de desactivarlo.']);
        }

        $warehouse->forceFill(['is_active' => ! $warehouse->is_active])->save();
        $this->audit->log($warehouse->is_active ? 'warehouse.activated' : 'warehouse.deactivated', "Almacén {$warehouse->code}", $warehouse);

        return back()->with('success', $warehouse->is_active ? 'Almacén activado.' : 'Almacén desactivado.');
    }
}
