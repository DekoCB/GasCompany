<?php

namespace Tests\Feature\Phase8;

use App\Modules\Customers\Models\Customer;
use App\Shared\Enums\RoleName;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DocumentLookupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seedRoles();
        Cache::flush();
    }

    private function lookup(string $type, string $number)
    {
        $user = $this->userWithRole(RoleName::Administrador);

        return $this->actingAs($user)->getJson(route('documents.lookup', ['type' => $type, 'number' => $number]));
    }

    public function test_guests_and_roles_without_permission_cannot_lookup(): void
    {
        $this->getJson(route('documents.lookup', ['type' => 'dni', 'number' => '12345678']))->assertUnauthorized();
        $cajero = $this->userWithRole(RoleName::Cajero);
        $this->actingAs($cajero)->getJson(route('documents.lookup', ['type' => 'dni', 'number' => '12345678']))->assertForbidden();
    }

    public function test_invalid_numbers_are_rejected_without_calling_the_service(): void
    {
        config(['services.document_lookup.token' => 'tok']);
        Http::fake();

        $this->lookup('dni', '123')->assertOk()->assertJson(['ok' => false, 'code' => 'invalid']);
        $this->lookup('ruc', '12345678901')->assertOk()->assertJson(['ok' => false, 'code' => 'invalid']);
        $this->lookup('ce', '123456789')->assertOk()->assertJson(['ok' => false, 'code' => 'unsupported']);
        Http::assertNothingSent();
    }

    public function test_without_token_uses_the_public_service_and_reports_existing_party(): void
    {
        config(['services.document_lookup.token' => null, 'services.document_lookup.public_url' => 'https://public.test/v1']);
        Http::fake([
            'public.test/v1/dni*' => Http::response(['nombre' => 'ROSA MARIA LOPEZ DIAZ']),
            'public.test/v1/ruc*' => Http::response(['nombre' => 'ANDES GAS S.A.C.', 'estado' => 'ACTIVO', 'condicion' => 'HABIDO', 'direccion' => 'AV. SOL 1', 'distrito' => 'CUSCO', 'provincia' => '-', 'departamento' => 'CUSCO']),
        ]);
        (new Customer(['document_type' => 'dni', 'document_number' => '45678912', 'name' => 'Cliente Uno', 'credit_limit' => '0']))->save();

        $this->lookup('dni', '45678912')->assertOk()
            ->assertJson(['ok' => true, 'data' => ['name' => 'Rosa Maria Lopez Diaz'], 'existing' => ['kind' => 'cliente', 'name' => 'Cliente Uno']]);
        $this->lookup('dni', '11111111')->assertOk()->assertJson(['ok' => true, 'existing' => null]);
        $this->lookup('ruc', '20415747986')->assertOk()->assertJson(['data' => ['address' => 'AV. SOL 1, CUSCO, CUSCO', 'status' => 'ACTIVO / HABIDO']]);
    }

    public function test_dni_and_ruc_data_is_mapped_from_the_service(): void
    {
        config(['services.document_lookup.token' => 'tok', 'services.document_lookup.url' => 'https://lookup.test/v2']);
        Http::fake([
            'lookup.test/v2/reniec/dni*' => Http::response(['nombres' => 'JUAN CARLOS', 'apellidoPaterno' => 'QUISPE', 'apellidoMaterno' => 'MAMANI']),
            'lookup.test/v2/sunat/ruc*' => Http::response([
                'razonSocial' => 'ANDES GAS S.A.C.', 'estado' => 'ACTIVO', 'condicion' => 'HABIDO',
                'direccion' => 'AV. EL SOL 123', 'distrito' => 'CUSCO', 'provincia' => 'CUSCO', 'departamento' => 'CUSCO',
            ]),
        ]);

        $this->lookup('dni', '45678912')->assertOk()->assertJson(['ok' => true, 'data' => ['name' => 'Juan Carlos Quispe Mamani']]);
        $this->lookup('ruc', '20415747986')->assertOk()->assertJson([
            'ok' => true,
            'data' => ['name' => 'ANDES GAS S.A.C.', 'address' => 'AV. EL SOL 123, CUSCO, CUSCO, CUSCO', 'status' => 'ACTIVO / HABIDO'],
        ]);
    }

    public function test_not_found_rate_limit_and_failures_are_reported_gracefully(): void
    {
        config(['services.document_lookup.token' => null, 'services.document_lookup.public_url' => 'https://public.test/v1']);
        Http::fake([
            'public.test/v1/dni*' => Http::sequence()->push([], 404)->push([], 429),
            'public.test/v1/ruc*' => Http::response('boom', 500),
        ]);

        $this->lookup('dni', '45678912')->assertOk()->assertJson(['ok' => false, 'code' => 'not_found']);
        $this->lookup('dni', '45678913')->assertOk()->assertJson(['ok' => false, 'code' => 'rate_limited']);
        $this->lookup('ruc', '20415747986')->assertOk()->assertJson(['ok' => false, 'code' => 'unavailable']);
    }

    public function test_a_failing_token_falls_back_to_the_public_service(): void
    {
        config(['services.document_lookup.token' => 'bad', 'services.document_lookup.url' => 'https://lookup.test/v2', 'services.document_lookup.public_url' => 'https://public.test/v1']);
        Http::fake([
            'lookup.test/v2/*' => Http::response(['message' => 'Unauthorized'], 401),
            'public.test/v1/dni*' => Http::response(['nombre' => 'ANA RUIZ']),
        ]);

        $this->lookup('dni', '45678912')->assertOk()->assertJson(['ok' => true, 'data' => ['name' => 'Ana Ruiz']]);
    }
}
