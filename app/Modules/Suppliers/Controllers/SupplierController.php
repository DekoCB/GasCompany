<?php

declare(strict_types=1);

namespace App\Modules\Suppliers\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Suppliers\Models\Supplier;
use App\Modules\Suppliers\Requests\SaveSupplierRequest;
use App\Shared\Enums\DocumentType;
use App\Shared\Services\AuditLogger;
use App\Shared\Support\DataTable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SupplierController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): Response
    {
        $status = $request->query('status');

        $query = Supplier::query()
            ->when($status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($status === 'inactive', fn ($q) => $q->where('is_active', false));

        $suppliers = DataTable::paginate(
            $request,
            $query,
            searchable: ['name', 'trade_name', 'document_number', 'email', 'phone'],
            sortable: ['name', 'document_number', 'is_active', 'created_at'],
            defaultSort: ['sort' => 'name', 'direction' => 'asc'],
        )->through(fn (Supplier $s) => [
            'id' => $s->id,
            'document_type' => $s->document_type,
            'document_number' => $s->document_number,
            'name' => $s->name,
            'trade_name' => $s->trade_name,
            'phone' => $s->phone,
            'email' => $s->email,
            'is_active' => $s->is_active,
        ]);

        return Inertia::render('Suppliers/Index', [
            'suppliers' => $suppliers,
            'filters' => [
                ...DataTable::state($request, 'name', 'asc'),
                'status' => in_array($status, ['active', 'inactive'], true) ? $status : '',
            ],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Suppliers/Form', ['supplier' => null, 'documentTypes' => DocumentType::options()]);
    }

    public function store(SaveSupplierRequest $request): RedirectResponse
    {
        $supplier = new Supplier($request->validated());
        $supplier->save();

        $this->audit->log('supplier.created', "Proveedor {$supplier->name} creado", $supplier, [
            'document' => $supplier->document_type.' '.$supplier->document_number,
        ]);

        return redirect()->route('suppliers.index')->with('success', "Proveedor {$supplier->name} creado.");
    }

    public function edit(Supplier $supplier): Response
    {
        return Inertia::render('Suppliers/Form', [
            'supplier' => $supplier->only([
                'id', 'document_type', 'document_number', 'name', 'trade_name', 'address',
                'phone', 'email', 'contact_name', 'notes', 'is_active',
            ]),
            'documentTypes' => DocumentType::options(),
        ]);
    }

    public function update(SaveSupplierRequest $request, Supplier $supplier): RedirectResponse
    {
        $supplier->fill($request->validated());
        $changed = array_keys($supplier->getDirty());
        $supplier->save();

        $this->audit->log('supplier.updated', "Proveedor {$supplier->name} actualizado", $supplier, ['fields' => $changed]);

        return redirect()->route('suppliers.index')->with('success', "Proveedor {$supplier->name} actualizado.");
    }

    public function toggleActive(Supplier $supplier): RedirectResponse
    {
        $supplier->forceFill(['is_active' => ! $supplier->is_active])->save();

        $this->audit->log(
            $supplier->is_active ? 'supplier.activated' : 'supplier.deactivated',
            'Proveedor '.$supplier->name.($supplier->is_active ? ' activado' : ' desactivado'),
            $supplier,
        );

        return back()->with('success', $supplier->is_active ? 'Proveedor activado.' : 'Proveedor desactivado.');
    }
}
