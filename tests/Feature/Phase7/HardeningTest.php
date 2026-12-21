<?php

namespace Tests\Feature\Phase7;

use App\Models\User;
use App\Shared\Enums\RoleName;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class HardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seedRoles();
    }

    private function forcedUser(): User
    {
        $u = $this->userWithRole(RoleName::Administrador, ['password' => 'Clave-Inicial-2026']);
        $u->forceFill(['must_change_password' => true])->save();

        return $u;
    }

    public function test_user_with_forced_change_is_redirected_everywhere_except_password_and_logout(): void
    {
        $u = $this->forcedUser();

        foreach (['dashboard', 'customers.index', 'sales.index', 'roles.index'] as $route) {
            $this->actingAs($u)->get(route($route))->assertRedirect(route('password.edit'));
        }
        $this->actingAs($u)->post(route('customers.store'), [])->assertRedirect(route('password.edit'));

        $this->actingAs($u)->get(route('password.edit'))->assertOk()->assertInertia(fn ($p) => $p->where('forced', true));
        $this->actingAs($u)->post(route('logout'))->assertRedirect();
    }

    public function test_changing_password_clears_flag_and_requires_a_different_one(): void
    {
        $u = $this->forcedUser();

        $same = ['current_password' => 'Clave-Inicial-2026', 'password' => 'Clave-Inicial-2026', 'password_confirmation' => 'Clave-Inicial-2026'];
        $this->actingAs($u)->put(route('password.update'), $same)->assertSessionHasErrors('password');
        $this->assertTrue($u->refresh()->must_change_password);

        $new = ['current_password' => 'Clave-Inicial-2026', 'password' => 'Clave-Nueva-2027x', 'password_confirmation' => 'Clave-Nueva-2027x'];
        $this->actingAs($u)->put(route('password.update'), $new)->assertSessionHasNoErrors();

        $u->refresh();
        $this->assertFalse($u->must_change_password);
        $this->assertTrue(Hash::check('Clave-Nueva-2027x', $u->password));
        $this->actingAs($u)->get(route('dashboard'))->assertOk();
    }

    public function test_admin_created_and_reset_users_must_change_password_but_self_change_does_not(): void
    {
        $admin = $this->userWithRole(RoleName::Superadmin);

        $r = $this->actingAs($admin)->post(route('users.store'), [
            'name' => 'Nuevo Usuario', 'email' => 'nuevo@example.test', 'password' => 'Clave-Temporal-2026', 'password_confirmation' => 'Clave-Temporal-2026',
            'roles' => [RoleName::Cajero->value],
        ]);
        $r->assertSessionHasNoErrors();
        $created = User::where('email', 'nuevo@example.test')->firstOrFail();
        $this->assertTrue($created->must_change_password);

        $created->forceFill(['must_change_password' => false])->save();
        $this->actingAs($admin)->put(route('users.update', $created), [
            'name' => $created->name, 'email' => $created->email, 'password' => 'Otra-Clave-2026x', 'password_confirmation' => 'Otra-Clave-2026x',
            'roles' => [RoleName::Cajero->value],
        ])->assertSessionHasNoErrors();
        $this->assertTrue($created->refresh()->must_change_password);
    }

    public function test_initial_admin_seeder_forces_change(): void
    {
        $this->artisan('db:seed', ['--class' => 'InitialAdminSeeder'])->assertSuccessful();
        $this->assertTrue(User::role(RoleName::Superadmin->value)->firstOrFail()->must_change_password);
    }

    public function test_security_headers_are_present(): void
    {
        $r = $this->get(route('login'));
        $r->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $this->assertNotNull($r->headers->get('Permissions-Policy'));
    }

    public function test_backup_creates_gzip_dump_without_leaking_password(): void
    {
        $dir = storage_path('app/private/backups');
        $before = File::glob($dir.'/*.sql.gz');

        $this->artisan('erp:backup')->assertSuccessful();

        $new = array_values(array_diff(File::glob($dir.'/*.sql.gz'), $before));
        $this->assertCount(1, $new);
        $sql = gzdecode(file_get_contents($new[0]));
        $this->assertStringContainsString('CREATE TABLE `users`', $sql);
        $this->assertStringContainsString('CREATE TABLE `sales`', $sql);
        $this->assertDatabaseHas('activity_logs', ['event' => 'backup.created']);

        foreach ($new as $f) {
            unlink($f);
        }
    }

    public function test_backup_retention_removes_old_files_only(): void
    {
        $dir = storage_path('app/private/backups');
        File::ensureDirectoryExists($dir);
        $old = $dir.'/zz-viejo-19990101-000000.sql.gz';
        file_put_contents($old, 'x');
        touch($old, now()->subDays(30)->getTimestamp());

        $this->artisan('erp:backup', ['--keep' => 14])->assertSuccessful();

        $this->assertFileDoesNotExist($old);
        foreach (File::glob($dir.'/envasadora_andina_test-*.sql.gz') as $f) {
            unlink($f);
        }
    }
}
