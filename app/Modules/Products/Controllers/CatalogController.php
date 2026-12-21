<?php

declare(strict_types=1);

namespace App\Modules\Products\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Products\Models\ProductCategory;
use App\Modules\Products\Models\Unit;
use App\Modules\Products\Requests\SaveCatalogItemRequest;
use App\Shared\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Categorías y unidades de medida. Son datos de apoyo del catálogo de productos.
 */
class CatalogController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(): Response
    {
        return Inertia::render('Products/Catalogs', [
            'categories' => ProductCategory::query()->withCount('products')->orderBy('name')->get(['id', 'name', 'is_active']),
            'units' => Unit::query()->withCount('products')->orderBy('code')->get(['id', 'code', 'name', 'is_active']),
        ]);
    }

    public function storeCategory(SaveCatalogItemRequest $request): RedirectResponse
    {
        $category = new ProductCategory($request->validated());
        $category->save();
        $this->audit->log('category.created', "Categoría {$category->name} creada", $category);

        return back()->with('success', 'Categoría creada.');
    }

    public function updateCategory(SaveCatalogItemRequest $request, ProductCategory $category): RedirectResponse
    {
        $category->fill($request->validated())->save();
        $this->audit->log('category.updated', "Categoría {$category->name} actualizada", $category);

        return back()->with('success', 'Categoría actualizada.');
    }

    public function toggleCategory(ProductCategory $category): RedirectResponse
    {
        $category->forceFill(['is_active' => ! $category->is_active])->save();
        $this->audit->log($category->is_active ? 'category.activated' : 'category.deactivated', "Categoría {$category->name}", $category);

        return back()->with('success', $category->is_active ? 'Categoría activada.' : 'Categoría desactivada.');
    }

    public function storeUnit(SaveCatalogItemRequest $request): RedirectResponse
    {
        $unit = new Unit($request->validated());
        $unit->save();
        $this->audit->log('unit.created', "Unidad {$unit->code} creada", $unit);

        return back()->with('success', 'Unidad creada.');
    }

    public function updateUnit(SaveCatalogItemRequest $request, Unit $unit): RedirectResponse
    {
        $unit->fill($request->validated())->save();
        $this->audit->log('unit.updated', "Unidad {$unit->code} actualizada", $unit);

        return back()->with('success', 'Unidad actualizada.');
    }

    public function toggleUnit(Unit $unit): RedirectResponse
    {
        $unit->forceFill(['is_active' => ! $unit->is_active])->save();
        $this->audit->log($unit->is_active ? 'unit.activated' : 'unit.deactivated', "Unidad {$unit->code}", $unit);

        return back()->with('success', $unit->is_active ? 'Unidad activada.' : 'Unidad desactivada.');
    }
}
