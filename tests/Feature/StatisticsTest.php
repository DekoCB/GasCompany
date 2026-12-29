<?php

namespace Tests\Feature;

use App\Modules\Customers\Models\Customer;
use App\Modules\Inventory\Enums\MovementReason;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Statistics\Services\ForecastService;
use App\Modules\Statistics\Services\StatisticsService;
use App\Shared\Enums\RoleName;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StatisticsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seedRoles();
    }

    private function sell(): void
    {
        $product = $this->makeProduct(['sale_price' => 48, 'weight_kg' => 10]);
        $wh = $this->makeWarehouse()->id;
        app(StockService::class)->move($wh, $product->id, 'in', MovementReason::AdjustmentIn, '50');
        $c = new Customer(['document_type' => 'dni', 'document_number' => '45678912', 'name' => 'Cliente Uno', 'credit_limit' => '1000']);
        $c->save();
        $this->actingAs($this->userWithRole(RoleName::Administrador))->post(route('sales.store'), [
            'customer_id' => $c->id, 'warehouse_id' => $wh, 'sale_date' => now()->toDateString(), 'payment_type' => 'cash',
            'items' => [['product_id' => $product->id, 'quantity' => '3', 'unit_price' => '48.00', 'loaned' => 1]],
        ])->assertSessionHasNoErrors();
    }

    public function test_series_tienen_un_punto_por_periodo_y_reflejan_las_ventas(): void
    {
        $this->sell();
        $today = now()->toDateString();
        $d = app(StatisticsService::class)->build(now()->subDays(6)->toDateString(), $today, 'day', null);

        $this->assertCount(7, $d['periods']);
        $this->assertCount(7, $d['trends']['kilos']);
        $this->assertSame(30.0, $d['trends']['kilos'][6]);
        $this->assertSame(144.0, $d['trends']['cash_sales'][6]);
        $this->assertSame(4.8, $d['trends']['price_per_kg'][6]);
        $this->assertNull($d['trends']['price_per_kg'][0]);
        $this->assertSame(1.0, $d['customers']['containers']['loans'][6]);
        $this->assertSame(1.0, $d['customers']['containers']['balance'][6]);
        $this->assertCount(7, $d['merma']['existence']);

        $month = app(StatisticsService::class)->build(now()->subMonths(2)->toDateString(), $today, 'month', null);
        $this->assertCount(3, $month['periods']);
    }

    public function test_pantalla_y_permisos(): void
    {
        $this->sell();
        $this->actingAs($this->userWithRole(RoleName::Administrador))->get(route('statistics.index', ['group' => 'week', 'from' => '2026-01-01', 'to' => '2026-12-31']))->assertOk();
        $this->actingAs($this->userWithRole(RoleName::EncargadoVentas))->get(route('statistics.index'))->assertOk();
        $this->actingAs($this->userWithRole(RoleName::Cajero))->get(route('statistics.index'))->assertForbidden();
    }

    public function test_proyecciones_siguen_bloqueadas_hasta_tener_historia(): void
    {
        $this->sell();
        $r = app(ForecastService::class)->readiness();
        $this->assertFalse($r['ready']);
        $this->assertSame(12, $r['min_months']);
        $this->assertCount(4, $r['analyses']);
        $this->assertNull(app(ForecastService::class)->run('forecast'));
    }
}
