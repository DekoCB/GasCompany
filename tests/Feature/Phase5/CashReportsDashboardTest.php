<?php

namespace Tests\Feature\Phase5;

use App\Modules\CashRegister\Models\CashMovement;
use App\Modules\CashRegister\Models\CashSession;
use App\Modules\Customers\Models\Customer;
use App\Modules\Inventory\Enums\MovementReason;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Sales\Models\Sale;
use App\Shared\Enums\RoleName;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CashReportsDashboardTest extends TestCase
{
    use RefreshDatabase;

    private int $warehouseId;

    private int $productId;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seedRoles();

        $product = $this->makeProduct(['sale_price' => 100, 'min_stock' => 5]);
        $this->productId = $product->id;
        $this->warehouseId = $this->makeWarehouse()->id;
        app(StockService::class)->move($this->warehouseId, $product->id, 'in', MovementReason::AdjustmentIn, '50');

        $this->customer = new Customer(['document_type' => 'dni', 'document_number' => '45678912', 'name' => 'Cliente Uno', 'credit_limit' => '1000']);
        $this->customer->save();
    }

    private function admin()
    {
        return $this->userWithRole(RoleName::Administrador);
    }

    private function sell($user, string $type = 'cash', string $qty = '2'): void
    {
        $payload = [
            'customer_id' => $this->customer->id, 'warehouse_id' => $this->warehouseId, 'sale_date' => now()->toDateString(),
            'payment_type' => $type, 'items' => [['product_id' => $this->productId, 'quantity' => $qty, 'unit_price' => '100.00']],
        ];
        if ($type === 'credit') {
            $payload += ['installments' => 2, 'interval_days' => 30];
        }
        $this->actingAs($user)->post(route('sales.store'), $payload)->assertSessionHasNoErrors();
    }

    public function test_cash_session_expected_amount_and_closing(): void
    {
        $user = $this->admin();
        $this->actingAs($user)->post(route('cash.open'), ['opening_amount' => '50.00'])->assertSessionHasNoErrors();

        $this->sell($user, 'cash', '2'); // +200 efectivo
        $this->sell($user, 'credit', '1'); // no entra: es a crédito

        $this->actingAs($user)->post(route('cash.movement'), ['type' => 'income', 'concept' => 'Sencillo', 'amount' => '30.00'])->assertSessionHasNoErrors();
        $this->actingAs($user)->post(route('cash.movement'), ['type' => 'expense', 'concept' => 'Útiles', 'amount' => '20.00'])->assertSessionHasNoErrors();

        // 50 + 200 + 30 - 20 = 260
        $this->actingAs($user)->get(route('cash.index'))->assertInertia(fn ($p) => $p
            ->where('current.summary.expected', '260.00')->where('current.summary.cash_sales', '200.00'));

        $this->actingAs($user)->post(route('cash.close'), ['counted_amount' => '255.00'])->assertSessionHasNoErrors();

        $session = CashSession::query()->firstOrFail();
        $this->assertSame(CashSession::CLOSED, $session->status);
        $this->assertSame('260.00', $session->expected_amount);
        $this->assertSame('-5.00', $session->difference);
    }

    public function test_cash_cannot_open_twice_or_move_when_closed(): void
    {
        $user = $this->admin();
        $this->actingAs($user)->post(route('cash.open'), ['opening_amount' => '0'])->assertSessionHasNoErrors();
        $this->actingAs($user)->post(route('cash.open'), ['opening_amount' => '0'])->assertSessionHasErrors('opening_amount');

        $this->actingAs($user)->post(route('cash.close'), ['counted_amount' => '0'])->assertSessionHasNoErrors();
        $this->actingAs($user)->post(route('cash.movement'), ['type' => 'income', 'concept' => 'Algo', 'amount' => '5'])->assertSessionHasErrors('amount');
        $this->actingAs($user)->post(route('cash.close'), ['counted_amount' => '0'])->assertSessionHasErrors('counted_amount');
    }

    public function test_cash_movement_validation_and_annulment(): void
    {
        $user = $this->admin();
        $this->actingAs($user)->post(route('cash.open'), ['opening_amount' => '10'])->assertSessionHasNoErrors();

        $this->actingAs($user)->post(route('cash.movement'), ['type' => 'income', 'concept' => 'Ok', 'amount' => '0'])->assertSessionHasErrors(['amount', 'concept']);
        $this->actingAs($user)->post(route('cash.movement'), ['type' => 'otro', 'concept' => 'Concepto', 'amount' => '5'])->assertSessionHasErrors('type');

        $this->actingAs($user)->post(route('cash.movement'), ['type' => 'expense', 'concept' => 'Taxi', 'amount' => '8'])->assertSessionHasNoErrors();
        $m = CashMovement::query()->firstOrFail();

        $this->actingAs($user)->post(route('cash.movement.annul', $m), ['reason' => 'x'])->assertSessionHasErrors('reason');
        $this->actingAs($user)->post(route('cash.movement.annul', $m), ['reason' => 'Error de digitación'])->assertSessionHasNoErrors();
        $this->assertSame(CashMovement::ANNULLED, $m->refresh()->status);

        $this->actingAs($user)->get(route('cash.index'))->assertInertia(fn ($p) => $p->where('current.summary.expected', '10.00'));
    }

    public function test_cash_permissions(): void
    {
        $cajero = $this->userWithRole(RoleName::Cajero);
        $this->actingAs($cajero)->get(route('cash.index'))->assertOk();
        $this->actingAs($cajero)->post(route('cash.open'), ['opening_amount' => '0'])->assertSessionHasNoErrors();
        $this->actingAs($cajero)->post(route('cash.movement'), ['type' => 'income', 'concept' => 'Ingreso', 'amount' => '5'])->assertSessionHasNoErrors();
        $m = CashMovement::query()->firstOrFail();
        // El cajero no tiene cash_register.annul.
        $this->actingAs($cajero)->post(route('cash.movement.annul', $m), ['reason' => 'Sin permiso'])->assertForbidden();

        $almacen = $this->userWithRole(RoleName::EncargadoAlmacen);
        $this->actingAs($almacen)->get(route('cash.index'))->assertForbidden();
        $this->actingAs($almacen)->post(route('cash.open'), ['opening_amount' => '0'])->assertForbidden();
    }

    public function test_reports_sales_collections_receivables_stock(): void
    {
        $user = $this->admin();
        $this->sell($user, 'cash', '1');   // 100
        $this->sell($user, 'credit', '3'); // 300 a crédito

        $get = fn (string $type) => $this->actingAs($user)->get(route('reports.index', ['type' => $type]));

        $get('sales')->assertOk()->assertInertia(fn ($p) => $p->where('report.totals.total', '400.00')->has('report.rows', 2));

        $sale = Sale::query()->where('payment_type', 'credit')->firstOrFail();
        $this->actingAs($user)->post(route('collections.store'), [
            'sale_id' => $sale->id, 'collection_date' => now()->toDateString(), 'amount' => '120.00', 'method' => 'cash',
        ])->assertSessionHasNoErrors();

        $get('collections')->assertInertia(fn ($p) => $p->where('report.totals.amount', '120.00'));
        $get('receivables')->assertInertia(fn ($p) => $p->where('report.totals.pending', '180.00')->where('report.totals.overdue', '0.00'));
        // Stock: 50 - 1 - 3 = 46 (mínimo 5): normal.
        $get('stock')->assertInertia(fn ($p) => $p->where('report.rows.0.quantity', '46.000')->where('report.rows.0.state', 'Normal'));
    }

    public function test_reports_exclude_annulled_and_validate_params(): void
    {
        $user = $this->admin();
        $this->sell($user, 'cash', '1');
        $sale = Sale::query()->firstOrFail();
        $this->actingAs($user)->post(route('sales.annul', $sale), ['reason' => 'Prueba de anulación'])->assertSessionHasNoErrors();

        $this->actingAs($user)->get(route('reports.index', ['type' => 'sales']))->assertInertia(fn ($p) => $p->where('report.totals.total', '0')->has('report.rows', 0));
        $this->actingAs($user)->get(route('reports.index', ['type' => 'hack']))->assertSessionHasErrors('type');
        $this->actingAs($user)->get(route('reports.index', ['type' => 'sales', 'from' => '2026-12-10', 'to' => '2026-12-01']))->assertSessionHasErrors('to');
    }

    public function test_report_csv_export_is_safe_and_permissioned(): void
    {
        $user = $this->admin();
        $this->customer->forceFill(['name' => '=HYPERLINK("http://x")'])->save();
        $this->sell($user, 'cash', '1');

        $response = $this->actingAs($user)->get(route('reports.export', ['type' => 'sales']));
        $response->assertOk();
        $csv = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringNotContainsString(';=HYPERLINK', $csv);

        // El encargado de ventas ve reportes pero no exporta.
        $ventas = $this->userWithRole(RoleName::EncargadoVentas);
        $this->actingAs($ventas)->get(route('reports.index'))->assertOk();
        $this->actingAs($ventas)->get(route('reports.export', ['type' => 'sales']))->assertForbidden();
        $this->actingAs($this->userWithRole(RoleName::Cajero))->get(route('reports.index'))->assertForbidden();
    }

    public function test_dashboard_kpis_by_permission(): void
    {
        $user = $this->admin();
        $this->sell($user, 'cash', '2');   // 200 hoy
        $this->sell($user, 'credit', '1'); // 100 crédito, sin cobrar

        $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertInertia(fn ($p) => $p
            ->where('kpis.sales.today', '300.00')
            ->has('kpis.sales.series', 30)
            ->where('kpis.receivables.pending', '100.00')
            ->where('kpis.collections.month', '0.00')
            ->where('kpis.stock.low', 0)
            ->where('kpis.cash.open', false));

        // Cajero: solo lo que su rol puede ver (ventas, cobranzas, caja); nada de cartera ni stock.
        $this->actingAs($this->userWithRole(RoleName::Cajero))->get(route('dashboard'))->assertOk()->assertInertia(fn ($p) => $p
            ->has('kpis.sales')->has('kpis.collections')->has('kpis.cash')->missing('kpis.receivables')->missing('kpis.stock'));
    }

    public function test_dashboard_low_stock_counts_product_at_minimum(): void
    {
        $user = $this->admin();
        // 50 en stock, mínimo 5: vender 45 deja 5 (<= mínimo).
        $this->sell($user, 'cash', '45');
        $this->actingAs($user)->get(route('dashboard'))->assertInertia(fn ($p) => $p->where('kpis.stock.low', 1));
        $this->actingAs($user)->get(route('reports.index', ['type' => 'stock']))->assertInertia(fn ($p) => $p->where('report.rows.0.state', 'Bajo mínimo'));
    }

    public function test_menu_shows_caja_and_reportes_but_not_invoicing(): void
    {
        $user = $this->admin();
        $this->actingAs($user)->get(route('dashboard'))->assertInertia(function ($p) {
            $keys = collect($p->toArray()['props']['navigation'])->flatMap(fn ($g) => collect($g['items'])->pluck('key'))->all();
            $this->assertContains('cash_register', $keys);
            $this->assertContains('reports', $keys);
            $this->assertNotContains('electronic_invoicing', $keys);
        });
    }

    public function test_report_xlsx_and_pdf_exports(): void
    {
        $user = $this->admin();
        $this->sell($user, 'cash', '1');

        $xlsx = $this->actingAs($user)->get(route('reports.export', ['type' => 'sales', 'format' => 'xlsx']));
        $xlsx->assertOk();
        $this->assertStringContainsString('spreadsheetml', (string) $xlsx->headers->get('content-type'));
        $this->assertSame('PK', substr($xlsx->baseResponse->getFile()->getContent(), 0, 2)); // xlsx = zip

        $pdf = $this->actingAs($user)->get(route('reports.export', ['type' => 'receivables', 'format' => 'pdf']));
        $pdf->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        $this->actingAs($user)->get(route('reports.export', ['type' => 'sales', 'format' => 'exe']))->assertSessionHasErrors('format');
    }

    public function test_statement_export_and_permission(): void
    {
        $user = $this->admin();
        $this->sell($user, 'credit', '1');

        $pdf = $this->actingAs($user)->get(route('statements.export', ['customer' => $this->customer->id, 'format' => 'pdf']));
        $pdf->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->actingAs($user)->get(route('statements.export', ['customer' => $this->customer->id, 'format' => 'xlsx']))->assertOk();
        $this->actingAs($user)->get(route('statements.export', ['customer' => 9999]))->assertSessionHasErrors('customer');
        $this->assertDatabaseHas('activity_logs', ['event' => 'statement.exported']);

        // Cobranzas tiene account_statements.export; Cajero no tiene ni ver.
        $this->actingAs($this->userWithRole(RoleName::EncargadoCobranzas))->get(route('statements.export', ['customer' => $this->customer->id]))->assertOk();
        $this->actingAs($this->userWithRole(RoleName::Cajero))->get(route('statements.export', ['customer' => $this->customer->id]))->assertForbidden();
    }
}
