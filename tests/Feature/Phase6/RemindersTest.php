<?php

namespace Tests\Feature\Phase6;

use App\Models\SystemParameter;
use App\Modules\Customers\Models\Customer;
use App\Modules\Inventory\Enums\MovementReason;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Notifications\Mail\PaymentReminderMail;
use App\Modules\Notifications\Models\NotificationLog;
use App\Modules\Sales\Models\Sale;
use App\Shared\Enums\RoleName;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class RemindersTest extends TestCase
{
    use RefreshDatabase;

    private int $warehouseId;

    private int $productId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seedRoles();
        $this->artisan('db:seed', ['--class' => 'SystemParametersSeeder']);

        $this->productId = $this->makeProduct(['sale_price' => 100])->id;
        $this->warehouseId = $this->makeWarehouse()->id;
        app(StockService::class)->move($this->warehouseId, $this->productId, 'in', MovementReason::AdjustmentIn, '100');
    }

    /** Usa save() (no update masivo) para que se invalide la caché de parámetros. */
    private function setParam(string $key, string $value): void
    {
        $p = SystemParameter::query()->where('key', $key)->firstOrFail();
        $p->value = $value;
        $p->save();
    }

    private function customer(string $doc, ?string $email): Customer
    {
        $c = new Customer(['document_type' => 'dni', 'document_number' => $doc, 'name' => 'Cliente '.$doc, 'email' => $email, 'credit_limit' => '5000']);
        $c->save();

        return $c;
    }

    /** Venta a crédito con 2 cuotas hace $daysAgo días (la 1.ª cuota vence a los 30 días de esa fecha). */
    private function creditSale(Customer $c, int $daysAgo): void
    {
        $this->actingAs($this->userWithRole(RoleName::Administrador))->post(route('sales.store'), [
            'customer_id' => $c->id, 'warehouse_id' => $this->warehouseId, 'sale_date' => now()->subDays($daysAgo)->toDateString(),
            'payment_type' => 'credit', 'installments' => 2, 'interval_days' => 30,
            'items' => [['product_id' => $this->productId, 'quantity' => '2', 'unit_price' => '100.00']],
        ])->assertSessionHasNoErrors();
    }

    public function test_candidates_include_overdue_and_due_soon_only(): void
    {
        $overdue = $this->customer('11111111', 'a@example.test');
        $this->creditSale($overdue, 45);        // cuota 1 vencida hace 15 días
        $soon = $this->customer('22222222', 'b@example.test');
        $this->creditSale($soon, 28);           // cuota 1 vence en 2 días (dentro de 3)
        $far = $this->customer('33333333', 'c@example.test');
        $this->creditSale($far, 5);             // vence en 25 días: no

        $admin = $this->userWithRole(RoleName::Administrador);
        $this->actingAs($admin)->get(route('notifications.index'))->assertOk()->assertInertia(fn ($p) => $p
            ->has('candidates', 2)->where('candidates.0.name', 'Cliente 11111111')->where('candidates.0.overdue', '100.00')
            ->where('candidates.1.overdue', '0.00'));
    }

    public function test_send_reminders_sends_one_mail_per_customer_and_logs(): void
    {
        Mail::fake();
        $a = $this->customer('11111111', 'a@example.test');
        $this->creditSale($a, 45);
        $b = $this->customer('44444444', null); // sin correo
        $this->creditSale($b, 45);

        $admin = $this->userWithRole(RoleName::Administrador);
        $this->actingAs($admin)->post(route('notifications.send'))->assertSessionHas('success');

        Mail::assertSent(PaymentReminderMail::class, 1);
        Mail::assertSent(PaymentReminderMail::class, fn ($m) => $m->hasTo('a@example.test') && $m->total === '100.00');
        $this->assertDatabaseHas('notification_logs', ['customer_id' => $a->id, 'status' => 'sent', 'created_by' => $admin->id]);
        $this->assertDatabaseHas('notification_logs', ['customer_id' => $b->id, 'status' => 'skipped']);
        $this->assertDatabaseHas('activity_logs', ['event' => 'notifications.reminders_sent']);
    }

    public function test_does_not_repeat_within_min_days_and_respects_selection(): void
    {
        Mail::fake();
        $a = $this->customer('11111111', 'a@example.test');
        $this->creditSale($a, 45);
        $b = $this->customer('55555555', 'b@example.test');
        $this->creditSale($b, 45);

        $admin = $this->userWithRole(RoleName::Administrador);
        $this->actingAs($admin)->post(route('notifications.send'), ['customers' => [$a->id]]);
        Mail::assertSent(PaymentReminderMail::class, 1);

        // Segundo envío a todos: A ya fue recordado, solo sale B.
        $this->actingAs($admin)->post(route('notifications.send'));
        Mail::assertSent(PaymentReminderMail::class, 2);
        Mail::assertSent(PaymentReminderMail::class, fn ($m) => $m->hasTo('b@example.test'));

        // Con el mínimo en 0 días vuelve a ser elegible.
        $this->setParam('notifications.min_days_between', '0');
        $this->actingAs($admin)->get(route('notifications.index'))->assertInertia(fn ($p) => $p->where('candidates.0.can_send', true));
    }

    public function test_paid_installments_and_annulled_sales_are_not_reminded(): void
    {
        $a = $this->customer('11111111', 'a@example.test');
        $this->creditSale($a, 45);
        $sale = Sale::query()->firstOrFail();
        $admin = $this->userWithRole(RoleName::Administrador);

        $this->actingAs($admin)->post(route('collections.store'), ['sale_id' => $sale->id, 'collection_date' => now()->toDateString(), 'amount' => '200.00', 'method' => 'cash']);
        $this->actingAs($admin)->get(route('notifications.index'))->assertInertia(fn ($p) => $p->has('candidates', 0));
    }

    public function test_send_failure_is_isolated_and_logged(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP caído'));
        $a = $this->customer('11111111', 'a@example.test');
        $this->creditSale($a, 45);

        $this->actingAs($this->userWithRole(RoleName::Administrador))->post(route('notifications.send'))->assertSessionHas('error');
        $this->assertDatabaseHas('notification_logs', ['customer_id' => $a->id, 'status' => 'failed', 'error' => 'SMTP caído']);
    }

    public function test_permissions_and_validation(): void
    {
        $this->actingAs($this->userWithRole(RoleName::Cajero))->get(route('notifications.index'))->assertForbidden();
        $this->actingAs($this->userWithRole(RoleName::EncargadoVentas))->post(route('notifications.send'))->assertForbidden();

        $cobranzas = $this->userWithRole(RoleName::EncargadoCobranzas);
        $this->actingAs($cobranzas)->get(route('notifications.index'))->assertOk();
        $this->actingAs($cobranzas)->post(route('notifications.send'), ['customers' => [999999]])->assertSessionHasErrors('customers.0');
    }

    public function test_command_respects_auto_flag_and_dry_run(): void
    {
        Mail::fake();
        $a = $this->customer('11111111', 'a@example.test');
        $this->creditSale($a, 45);

        $this->artisan('erp:send-reminders')->expectsOutputToContain('desactivado')->assertSuccessful();
        Mail::assertNothingSent();

        $this->artisan('erp:send-reminders', ['--dry-run' => true])->expectsOutputToContain('se enviaría')->assertSuccessful();
        Mail::assertNothingSent();

        $this->setParam('notifications.auto_enabled', '1');
        $this->artisan('erp:send-reminders')->expectsOutputToContain('Enviados: 1')->assertSuccessful();
        Mail::assertSent(PaymentReminderMail::class, 1);
        $this->assertSame(1, NotificationLog::query()->where('status', 'sent')->count());
    }

    public function test_mail_template_renders_amounts_and_overdue_flag(): void
    {
        $html = (new PaymentReminderMail('Ana Torres', 'Empresa Demo', [
            ['sale' => 'V-000001', 'number' => 1, 'due_date' => '2026-12-01', 'pending' => '100.00', 'overdue' => true],
        ], '100.00'))->render();

        $this->assertStringContainsString('Ana Torres', $html);
        $this->assertStringContainsString('S/ 100.00', $html);
        $this->assertStringContainsString('vencida', $html);
        $this->assertStringContainsString('01/12/2026', $html);
    }
}
