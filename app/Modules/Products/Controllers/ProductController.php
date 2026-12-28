<?php

declare(strict_types=1);

namespace App\Modules\Products\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Products\Models\Product;
use App\Modules\Products\Models\ProductCategory;
use App\Modules\Products\Models\Unit;
use App\Modules\Products\Requests\SaveProductRequest;
use App\Shared\Services\AuditLogger;
use App\Shared\Support\DataTable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProductController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): Response
    {
        $status = $request->query('status');
        $category = (int) $request->query('category', 0);

        $query = Product::query()
            ->with(['category:id,name', 'unit:id,code'])
            ->when($status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($status === 'inactive', fn ($q) => $q->where('is_active', false))
            ->when($category > 0, fn ($q) => $q->where('category_id', $category));

        $products = DataTable::paginate(
            $request,
            $query,
            searchable: ['sku', 'name'],
            sortable: ['sku', 'name', 'sale_price', 'weight_kg', 'is_active', 'created_at'],
            defaultSort: ['sort' => 'name', 'direction' => 'asc'],
        )->through(fn (Product $p) => [
            'id' => $p->id,
            'sku' => $p->sku,
            'name' => $p->name,
            'category' => $p->category?->name,
            'unit' => $p->unit->code,
            'sale_price' => $p->sale_price,
            'weight_kg' => $p->weight_kg,
            'is_inventoried' => $p->is_inventoried,
            'is_active' => $p->is_active,
        ]);

        return Inertia::render('Products/Index', [
            'products' => $products,
            'filters' => [
                ...DataTable::state($request, 'name', 'asc'),
                'status' => in_array($status, ['active', 'inactive'], true) ? $status : '',
                'category' => $category > 0 ? (string) $category : '',
            ],
            'categories' => ProductCategory::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Products/Form', ['product' => null, ...$this->options()]);
    }

    public function store(SaveProductRequest $request): RedirectResponse
    {
        $product = new Product($request->validated());
        $product->save();

        $this->audit->log('product.created', "Producto {$product->sku} creado", $product, ['name' => $product->name]);

        return redirect()->route('products.index')->with('success', "Producto {$product->name} creado.");
    }

    public function edit(Product $product): Response
    {
        return Inertia::render('Products/Form', [
            'product' => $product->only([
                'id', 'sku', 'name', 'description', 'category_id', 'unit_id',
                'sale_price', 'wholesale_price', 'is_inventoried', 'min_stock', 'is_active', 'weight_kg',
            ]),
            ...$this->options(),
        ]);
    }

    public function update(SaveProductRequest $request, Product $product): RedirectResponse
    {
        $data = $request->validated();

        // Quitar el control de inventario de un producto con historial dejaría el kardex sin sentido.
        if (! $data['is_inventoried'] && $product->is_inventoried && StockMovement::query()->where('product_id', $product->id)->exists()) {
            throw ValidationException::withMessages([
                'is_inventoried' => 'El producto ya tiene movimientos de inventario; no se puede quitar el control de stock.',
            ]);
        }

        $product->fill($data);
        $changed = array_keys($product->getDirty());
        $product->save();

        $this->audit->log('product.updated', "Producto {$product->sku} actualizado", $product, ['fields' => $changed]);

        return redirect()->route('products.index')->with('success', "Producto {$product->name} actualizado.");
    }

    public function toggleActive(Product $product): RedirectResponse
    {
        $product->forceFill(['is_active' => ! $product->is_active])->save();

        $this->audit->log(
            $product->is_active ? 'product.activated' : 'product.deactivated',
            "Producto {$product->sku}".($product->is_active ? ' activado' : ' desactivado'),
            $product,
        );

        return back()->with('success', $product->is_active ? 'Producto activado.' : 'Producto desactivado.');
    }

    /** @return array<string, mixed> */
    private function options(): array
    {
        return [
            'categories' => ProductCategory::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'units' => Unit::query()->where('is_active', true)->orderBy('code')->get(['id', 'code', 'name']),
        ];
    }
}
