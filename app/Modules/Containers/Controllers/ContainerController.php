<?php

declare(strict_types=1);

namespace App\Modules\Containers\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Containers\Models\ContainerMovement;
use App\Modules\Customers\Models\Customer;
use App\Modules\Products\Models\Product;
use App\Shared\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Balones (envases) prestados a clientes: préstamos, devoluciones y saldo. */
class ContainerController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(): Response
    {
        $signed = ContainerMovement::SIGNED_SUM;

        $balances = DB::table('container_movements as m')
            ->join('customers as c', 'c.id', '=', 'm.customer_id')->join('products as p', 'p.id', '=', 'm.product_id')
            ->groupBy('c.id', 'c.name', 'p.id', 'p.name')->havingRaw("{$signed} > 0")->orderBy('c.name')->orderBy('p.name')
            ->selectRaw("c.id as customer_id, c.name as customer, p.id as product_id, p.name as product, {$signed} as balance, max(m.movement_date) as last_date")
            ->get();

        $history = DB::table('container_movements as m')
            ->join('customers as c', 'c.id', '=', 'm.customer_id')->join('products as p', 'p.id', '=', 'm.product_id')
            ->orderByDesc('m.movement_date')->orderByDesc('m.id')->limit(40)
            ->get(['m.id', 'm.movement_date as date', 'm.type', 'm.quantity', 'm.notes', 'c.name as customer', 'p.name as product']);

        return Inertia::render('Containers/Index', [
            'balances' => $balances,
            'history' => $history,
            'total' => (int) $balances->sum('balance'),
            'customers' => Customer::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            // Envases: productos con SKU de balón/cilindro o cuya categoría es de balones.
            'products' => Product::query()->where('is_active', true)->whereHas('category', fn ($q) => $q->where('name', 'like', '%Balon%'))
                ->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'customer_id' => ['required', 'integer', Rule::exists('customers', 'id')],
            'product_id' => ['required', 'integer', Rule::exists('products', 'id')],
            'type' => ['required', Rule::in([ContainerMovement::LOAN, ContainerMovement::RETURN])],
            'quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'movement_date' => ['required', 'date', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:300'],
        ], [], ['customer_id' => 'cliente', 'product_id' => 'envase', 'type' => 'tipo', 'quantity' => 'cantidad', 'movement_date' => 'fecha', 'notes' => 'observaciones']);

        DB::transaction(function () use ($data, $request) {
            // Bloquea al cliente para que dos devoluciones simultáneas no dejen saldo negativo.
            Customer::query()->lockForUpdate()->findOrFail($data['customer_id']);

            if ($data['type'] === ContainerMovement::RETURN) {
                $balance = ContainerMovement::balance((int) $data['customer_id'], (int) $data['product_id']);
                if ((int) $data['quantity'] > $balance) {
                    throw ValidationException::withMessages(['quantity' => "El cliente solo tiene {$balance} envases de este tipo."]);
                }
            }

            $movement = new ContainerMovement($data);
            $movement->forceFill(['created_by' => $request->user()->id])->save();

            $this->audit->log('containers.movement', $data['type'] === 'loan' ? 'Préstamo de envases' : 'Devolución de envases', $movement, ['quantity' => $data['quantity']]);
        });

        return back()->with('success', 'Movimiento registrado.');
    }
}
