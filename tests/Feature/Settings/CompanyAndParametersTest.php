<?php

namespace Tests\Feature\Settings;

use App\Models\CompanySetting;
use App\Models\SystemParameter;
use App\Shared\Enums\RoleName;
use Database\Seeders\CompanySettingsSeeder;
use Database\Seeders\SystemParametersSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CompanyAndParametersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seedRoles();
        $this->seed([SystemParametersSeeder::class, CompanySettingsSeeder::class]);
    }

    /** @return array<string, mixed> */
    private function company(array $overrides = []): array
    {
        return array_merge([
            'ruc' => '20415747986',
            'legal_name' => 'ENVASADORA ANDINA DE GAS COMPANY S.A.',
            'trade_name' => 'Andina Gas',
            'fiscal_address' => 'Jr. Ejemplo 123, Huancayo',
            'phone' => '064-123456',
            'email' => 'contacto@example.com',
            'website' => 'andina.example.com',
            'currency' => 'PEN',
        ], $overrides);
    }

    public function test_el_seeder_deja_la_empresa_y_los_parametros_provisionales(): void
    {
        $this->assertSame('20415747986', CompanySetting::current()->ruc);
        $this->assertSame('18.00', SystemParameter::value('tax.igv_rate'));
        $this->assertFalse(SystemParameter::value('inventory.allow_negative_stock'));
        $this->assertTrue(SystemParameter::value('credit.allow_exceed_limit_with_approval'));
    }

    public function test_los_seeders_se_pueden_repetir_sin_pisar_ajustes(): void
    {
        SystemParameter::where('key', 'tax.igv_rate')->first()->forceFill(['value' => '10.00'])->save();

        $this->seed([SystemParametersSeeder::class, CompanySettingsSeeder::class]);

        $this->assertSame('10.00', SystemParameter::value('tax.igv_rate'));
        $this->assertSame(1, CompanySetting::count());
    }

    public function test_solo_con_settings_view_se_ven_las_pantallas(): void
    {
        $this->actingAs($this->userWithRole(RoleName::Cajero))->get('/configuracion/empresa')->assertForbidden();
        $this->actingAs($this->userWithRole(RoleName::Cajero))->get('/configuracion/parametros')->assertForbidden();

        $this->actingAs($this->userWithRole(RoleName::Administrador))->get('/configuracion/empresa')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Settings/Company')->where('company.ruc', '20415747986'));
    }

    public function test_actualiza_la_empresa_con_ruc_valido_y_audita_los_campos(): void
    {
        $admin = $this->userWithRole(RoleName::Administrador);

        $this->actingAs($admin)->put('/configuracion/empresa', $this->company())->assertRedirect();

        $this->assertSame('Andina Gas', CompanySetting::current()->trade_name);
        $this->assertSame($admin->id, CompanySetting::current()->updated_by);
        $this->assertDatabaseHas('activity_logs', ['event' => 'settings.company_updated', 'user_id' => $admin->id]);
    }

    public function test_rechaza_ruc_invalido_y_datos_incorrectos(): void
    {
        $admin = $this->userWithRole(RoleName::Administrador);

        $this->actingAs($admin)->put('/configuracion/empresa', $this->company(['ruc' => '20415747987']))->assertSessionHasErrors('ruc');
        $this->actingAs($admin)->put('/configuracion/empresa', $this->company(['legal_name' => '']))->assertSessionHasErrors('legal_name');
        $this->actingAs($admin)->put('/configuracion/empresa', $this->company(['email' => 'no']))->assertSessionHasErrors('email');
        $this->actingAs($admin)->put('/configuracion/empresa', $this->company(['currency' => 'EUR']))->assertSessionHasErrors('currency');

        $this->assertSame('20415747986', CompanySetting::current()->ruc);
    }

    public function test_quien_solo_puede_ver_no_puede_guardar(): void
    {
        $gerente = $this->userWithRole(RoleName::GerenteGeneral);
        $role = Role::findByName('cajero');
        $role->givePermissionTo('settings.view');
        $cajero = $this->userWithRole(RoleName::Cajero);

        $this->actingAs($cajero)->get('/configuracion/empresa')->assertOk();
        $this->actingAs($cajero)->put('/configuracion/empresa', $this->company(['legal_name' => 'Hackeada']))->assertForbidden();
        $this->actingAs($cajero)->put('/configuracion/parametros', ['values' => ['tax.igv_rate' => '1']])->assertForbidden();

        $this->assertNotSame('Hackeada', CompanySetting::current()->legal_name);
        $this->assertSame('18.00', SystemParameter::value('tax.igv_rate'));
        $this->assertNotNull($gerente);
    }

    public function test_actualiza_parametros_con_tipos_correctos_y_la_cache_se_invalida(): void
    {
        $admin = $this->userWithRole(RoleName::Administrador);

        // Calienta la caché con el valor anterior.
        $this->assertSame('18.00', SystemParameter::value('tax.igv_rate'));

        $this->actingAs($admin)->put('/configuracion/parametros', ['values' => [
            'tax.igv_rate' => '18.50',
            'inventory.allow_negative_stock' => true,
            'credit.allow_exceed_limit_with_approval' => false,
        ]])->assertRedirect();

        $this->assertSame('18.50', SystemParameter::value('tax.igv_rate'));
        $this->assertTrue(SystemParameter::value('inventory.allow_negative_stock'));
        $this->assertFalse(SystemParameter::value('credit.allow_exceed_limit_with_approval'));
        $this->assertDatabaseHas('activity_logs', ['event' => 'settings.parameter_updated']);
    }

    public function test_rechaza_valores_de_parametros_con_tipo_incorrecto_y_no_guarda_nada(): void
    {
        $admin = $this->userWithRole(RoleName::Administrador);

        $this->actingAs($admin)->put('/configuracion/parametros', ['values' => [
            'tax.igv_rate' => 'abc',
            'inventory.allow_negative_stock' => true,
        ]])->assertSessionHasErrors('values.tax.igv_rate');

        $this->assertSame('18.00', SystemParameter::value('tax.igv_rate'));
        $this->assertFalse(SystemParameter::value('inventory.allow_negative_stock'), 'Se guardó parcialmente.');
    }

    public function test_no_se_pueden_crear_parametros_desconocidos_por_la_interfaz(): void
    {
        $admin = $this->userWithRole(RoleName::Administrador);

        $this->actingAs($admin)->put('/configuracion/parametros', ['values' => ['clave.inventada' => 'x']]);

        $this->assertDatabaseMissing('system_parameters', ['key' => 'clave.inventada']);
    }
}
