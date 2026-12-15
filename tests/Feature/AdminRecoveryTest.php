<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminRecoveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_migration_provisions_an_active_admin_that_can_sign_in_locally(): void
    {
        $admin = User::where('username', 'admin')->firstOrFail();
        $this->assertTrue(Hash::check('Password.1', $admin->password));
        $this->assertNotSame('Password.1', $admin->password);
        $this->assertTrue($admin->local_login_enabled);
        $this->assertSame('approved', $admin->access_status);
        $this->post(route('auth.login'), ['login'=>'admin', 'password'=>'Password.1'])
            ->assertRedirect(route('dashboard'))->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($admin);
        $this->get(route('users.index'))->assertOk();
    }

    public function test_migration_repairs_existing_admin_and_rollback_preserves_account(): void
    {
        $admin = User::where('username', 'admin')->firstOrFail();
        $admin->update(['is_active'=>false, 'local_login_enabled'=>false, 'role'=>'VIEWER', 'access_status'=>'pending',
            'sso_object_id'=>'22222222-2222-4222-8222-222222222222', 'password'=>'OldPassword123']);
        Role::where('code', 'ADMIN')->update(['is_active'=>false]);
        $migration = require database_path('migrations/2026_12_15_020000_provision_local_admin_account.php');
        $migration->up();
        $admin->refresh();
        $this->assertSame('ADMIN', $admin->role);
        $this->assertTrue($admin->is_active);
        $this->assertTrue($admin->hasPermission('users.manage'));
        $this->assertSame('22222222-2222-4222-8222-222222222222', $admin->sso_object_id);
        $this->assertTrue(Hash::check('Password.1', $admin->password));
        $this->assertSame(1, User::where('username', 'admin')->count());
        $migration->down();
        $this->assertDatabaseHas('users', ['id'=>$admin->id, 'username'=>'admin']);
    }

    public function test_sso_failure_page_is_public_and_does_not_offer_a_password_form(): void
    {
        $this->get(route('auth.contact-admin'))->assertOk()->assertSee('Hubungi Administrator / IT')
            ->assertSee('Coba masuk kembali dengan SSO')->assertDontSee('name="password"', false)->assertDontSee(route('login'));
    }
}
