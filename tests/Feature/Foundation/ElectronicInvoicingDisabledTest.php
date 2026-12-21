<?php

namespace Tests\Feature\Foundation;

use App\Shared\Enums\RoleName;
use App\Shared\Support\ModuleRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Decisión del proyecto: la facturación electrónica (SUNAT) NO está habilitada
 * todavía. Estas pruebas garantizan que el módulo no deja ninguna huella
 * activa y que, a la vez, queda preparado para activarse más adelante.
 */
class ElectronicInvoicingDisabledTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seedRoles();
    }

    public function test_el_modulo_esta_deshabilitado_por_defecto(): void
    {
        $this->assertFalse(ModuleRegistry::isEnabled('electronic_invoicing'));
        $this->assertFalse(ModuleRegistry::enabled()->has('electronic_invoicing'));
    }

    public function test_no_registra_ninguna_ruta(): void
    {
        $matching = collect(Route::getRoutes())
            ->filter(fn ($route) => preg_match('/factur|invoic|sunat|comprobante/i', $route->uri().' '.$route->getName()));

        $this->assertCount(0, $matching, 'Hay rutas de facturación registradas: '.$matching->map->uri()->implode(', '));
    }

    public function test_las_urls_de_facturacion_responden_404_incluso_para_el_superadministrador(): void
    {
        $superadmin = $this->userWithRole(RoleName::Superadmin);

        $this->actingAs($superadmin)->get('/facturacion')->assertNotFound();
        $this->actingAs($superadmin)->get('/facturacion-electronica')->assertNotFound();
    }

    public function test_no_aparece_en_el_menu_de_nadie(): void
    {
        foreach ([RoleName::Superadmin, RoleName::Administrador, RoleName::GerenteGeneral] as $role) {
            $user = $this->userWithRole($role);
            $keys = collect(ModuleRegistry::navigationFor($user))->pluck('items')->flatten(1)->pluck('key');

            $this->assertNotContains('electronic_invoicing', $keys->all(), "Aparece para {$role->value}");
        }
    }

    public function test_sus_permisos_ya_existen_para_cuando_se_active(): void
    {
        $this->assertSame(5, Permission::where('name', 'like', 'electronic_invoicing.%')->count());
    }

    public function test_los_roles_operativos_no_reciben_permisos_de_facturacion_por_defecto(): void
    {
        foreach ([RoleName::EncargadoVentas, RoleName::Cajero, RoleName::EncargadoCobranzas] as $role) {
            $user = $this->userWithRole($role);

            $this->assertFalse($user->can('electronic_invoicing.create'), $role->value);
            $this->assertFalse($user->can('electronic_invoicing.configure'), $role->value);
        }
    }

    public function test_se_activa_solo_con_el_interruptor_de_configuracion(): void
    {
        config(['modules.modules.electronic_invoicing.enabled' => true]);

        $this->assertTrue(ModuleRegistry::isEnabled('electronic_invoicing'));
        $this->assertTrue(ModuleRegistry::enabled()->has('electronic_invoicing'));
    }
}
