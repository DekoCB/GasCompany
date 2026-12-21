<?php

namespace Tests\Feature\Inventory;

use App\Models\SystemParameter;
use App\Modules\Inventory\Enums\MovementReason;
use App\Modules\Inventory\Models\StockLevel;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Services\InsufficientStockException;
use App\Modules\Inventory\Services\StockService;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class StockServiceTest extends TestCase
{
    use RefreshDatabase;

    private StockService $stock;

    protected function setUp(): void
    {
        parent::setUp();
        $this->stock = app(StockService::class);
        SystemParameter::query()->updateOrCreate(
            ['key' => 'inventory.allow_negative_stock'],
            ['value' => '0', 'type' => 'boolean', 'group' => 'inventario', 'label' => 'Permitir stock negativo'],
        );
    }

    private function level(int $warehouse, int $product): string
    {
        return (string) StockLevel::query()->where('warehouse_id', $warehouse)->where('product_id', $product)->value('quantity');
    }

    public function test_ingreso_y_salida_actualizan_saldo_y_kardex(): void
    {
        $w = $this->makeWarehouse();
        $p = $this->makeProduct();

        $this->stock->move($w->id, $p->id, 'in', MovementReason::AdjustmentIn, '10.500', '2.5000');
        $out = $this->stock->move($w->id, $p->id, 'out', MovementReason::AdjustmentOut, '4.250');

        $this->assertSame('6.250', $this->level($w->id, $p->id));
        $this->assertSame('6.250', (string) $out->balance_after);
        $this->assertSame(2, StockMovement::count());
    }

    public function test_no_permite_stock_negativo_por_defecto(): void
    {
        $w = $this->makeWarehouse();
        $p = $this->makeProduct();
        $this->stock->move($w->id, $p->id, 'in', MovementReason::AdjustmentIn, '3');

        try {
            $this->stock->move($w->id, $p->id, 'out', MovementReason::AdjustmentOut, '3.001');
            $this->fail('Permitió stock negativo.');
        } catch (InsufficientStockException) {
            $this->assertSame('3.000', $this->level($w->id, $p->id));
            $this->assertSame(1, StockMovement::count(), 'No debe quedar movimiento de la salida rechazada.');
        }
    }

    public function test_permite_negativo_si_el_parametro_lo_autoriza(): void
    {
        SystemParameter::query()->where('key', 'inventory.allow_negative_stock')->firstOrFail()->update(['value' => '1']);
        $w = $this->makeWarehouse();
        $p = $this->makeProduct();

        $this->stock->move($w->id, $p->id, 'out', MovementReason::AdjustmentOut, '2');

        $this->assertSame('-2.000', $this->level($w->id, $p->id));
    }

    public function test_rechaza_cantidades_invalidas_y_productos_sin_control_de_stock(): void
    {
        $w = $this->makeWarehouse();
        $p = $this->makeProduct();
        $service = $this->makeProduct(['is_inventoried' => false]);

        foreach (['0', '-1', 'abc'] as $bad) {
            try {
                $this->stock->move($w->id, $p->id, 'in', MovementReason::AdjustmentIn, $bad);
                $this->fail("Aceptó la cantidad {$bad}");
            } catch (DomainException) {
                $this->assertSame(0, StockMovement::count());
            }
        }

        $this->expectException(DomainException::class);
        $this->stock->move($w->id, $service->id, 'in', MovementReason::AdjustmentIn, '1');
    }

    public function test_el_kardex_es_inmutable(): void
    {
        $w = $this->makeWarehouse();
        $p = $this->makeProduct();
        $m = $this->stock->move($w->id, $p->id, 'in', MovementReason::AdjustmentIn, '1');

        try {
            $m->update(['quantity' => 99]);
            $this->fail('Se pudo modificar un movimiento.');
        } catch (LogicException) {
            $this->assertSame('1.000', (string) $m->fresh()->quantity);
        }

        $this->expectException(LogicException::class);
        $m->delete();
    }

    public function test_la_reversion_compensa_una_sola_vez(): void
    {
        $w = $this->makeWarehouse();
        $p = $this->makeProduct();
        $m = $this->stock->move($w->id, $p->id, 'in', MovementReason::AdjustmentIn, '5');

        $reversal = $this->stock->reverse($m, MovementReason::Reversal, 'error de digitación');

        $this->assertSame('0.000', $this->level($w->id, $p->id));
        $this->assertSame($m->id, $reversal->reverses_id);
        $this->assertSame('out', $reversal->direction);

        try {
            $this->stock->reverse($m, MovementReason::Reversal);
            $this->fail('Se revirtió dos veces.');
        } catch (DomainException) {
            $this->assertSame('0.000', $this->level($w->id, $p->id));
        }

        $this->expectException(DomainException::class);
        $this->stock->reverse($reversal, MovementReason::Reversal); // una reversión no se revierte
    }

    public function test_la_reversion_no_puede_dejar_stock_negativo(): void
    {
        $w = $this->makeWarehouse();
        $p = $this->makeProduct();
        $in = $this->stock->move($w->id, $p->id, 'in', MovementReason::AdjustmentIn, '5');
        $this->stock->move($w->id, $p->id, 'out', MovementReason::AdjustmentOut, '4');

        $this->expectException(InsufficientStockException::class);
        $this->stock->reverse($in, MovementReason::Reversal);
    }

    public function test_transferencia_es_atomica(): void
    {
        $a = $this->makeWarehouse('A');
        $b = $this->makeWarehouse('B');
        $p = $this->makeProduct();
        $this->stock->move($a->id, $p->id, 'in', MovementReason::AdjustmentIn, '10');

        $this->stock->transfer($a->id, $b->id, $p->id, '4', null, null);
        $this->assertSame('6.000', $this->level($a->id, $p->id));
        $this->assertSame('4.000', $this->level($b->id, $p->id));

        try {
            $this->stock->transfer($a->id, $b->id, $p->id, '100', null, null);
            $this->fail('Transfirió más de lo disponible.');
        } catch (InsufficientStockException) {
            $this->assertSame('6.000', $this->level($a->id, $p->id));
            $this->assertSame('4.000', $this->level($b->id, $p->id));
        }

        $this->expectException(DomainException::class);
        $this->stock->transfer($a->id, $a->id, $p->id, '1', null, null);
    }

    public function test_usa_aritmetica_decimal_exacta(): void
    {
        $w = $this->makeWarehouse();
        $p = $this->makeProduct();

        for ($i = 0; $i < 10; $i++) {
            $this->stock->move($w->id, $p->id, 'in', MovementReason::AdjustmentIn, '0.1');
        }

        $this->assertSame('1.000', $this->level($w->id, $p->id));
    }
}
