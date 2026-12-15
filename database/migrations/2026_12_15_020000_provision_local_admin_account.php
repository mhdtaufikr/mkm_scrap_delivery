<?php

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            $role = Role::firstOrNew(['code' => 'ADMIN']);
            $role->fill([
                'name' => $role->name ?: 'Administrator', 'is_active' => true,
                'permissions' => array_values(array_unique([...($role->permissions ?? []), 'users.manage', 'roles.manage', 'approvals.manage'])),
            ])->save();

            $user = User::firstOrNew(['username' => 'admin']);
            if (! $user->exists) {
                $user->fill(['name' => 'Administrator', 'email' => 'admin@system.local']);
            }
            $user->fill([
                'password' => Hash::make('Password.1'), 'role' => 'ADMIN',
                'access_status' => 'approved', 'is_active' => true,
                'local_login_enabled' => true, 'must_change_password' => false,
            ]);
            $user->remember_token = null;
            $user->save();
            DB::table('sessions')->where('user_id', $user->id)->delete();
        });
    }

    public function down(): void
    {
        // Preserve administrator access and audit history when rolling back.
    }
};
