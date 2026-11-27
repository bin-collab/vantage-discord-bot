<?php

namespace Tests\Feature\Security;

use App\Enums\StaffRole;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class RbacAndAuditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
    }

    public function test_admin_without_mfa_can_access_panel_directly(): void
    {
        $admin = $this->createUserWithRole(StaffRole::Admin, withMfa: false);

        $this->actingAs($admin)
            ->get('/admin')
            ->assertOk();
    }

    public function test_admin_with_mfa_can_access_admin_panel(): void
    {
        $admin = $this->createUserWithRole(StaffRole::Admin, withMfa: true);

        $this->actingAs($admin)
            ->get('/admin')
            ->assertOk();
    }

    public function test_inactive_or_roleless_user_cannot_access_admin_panel(): void
    {
        $rolelessUser = User::factory()->create([
            'app_authentication_secret' => 'TESTSECRETKEY123456',
            'is_active' => true,
        ]);

        $this->actingAs($rolelessUser)
            ->get('/admin')
            ->assertForbidden();

        $inactiveAdmin = $this->createUserWithRole(StaffRole::Admin, withMfa: true, isActive: false);

        $this->actingAs($inactiveAdmin)
            ->get('/admin')
            ->assertForbidden();
    }

    public function test_owner_cannot_be_modified_or_deleted_by_regular_admin(): void
    {
        $owner = $this->createUserWithRole(StaffRole::Owner, withMfa: true);
        $admin = $this->createUserWithRole(StaffRole::Admin, withMfa: true);

        $this->assertFalse($admin->can('update', $owner));
        $this->assertFalse($admin->can('delete', $owner));
        $this->assertTrue($owner->can('update', $admin));

        $this->actingAs($admin)
            ->get("/admin/users/{$owner->getKey()}/edit")
            ->assertForbidden();
    }

    public function test_marketing_role_cannot_access_staff_or_audit_logs(): void
    {
        $marketing = $this->createUserWithRole(StaffRole::Marketing, withMfa: true);

        $this->actingAs($marketing)
            ->get('/admin/users')
            ->assertForbidden();

        $this->actingAs($marketing)
            ->get('/admin/audit-logs')
            ->assertForbidden();
    }

    public function test_compliance_role_can_view_audit_logs_but_cannot_modify_them(): void
    {
        $compliance = $this->createUserWithRole(StaffRole::Compliance, withMfa: true);
        $log = AuditLog::query()->create([
            'actor_type' => 'system',
            'actor_id' => '0',
            'actor_name' => 'system',
            'action' => 'system.boot',
            'result' => 'success',
            'created_at' => now()->utc(),
        ]);

        $this->actingAs($compliance)
            ->get('/admin/audit-logs')
            ->assertOk();

        $this->assertFalse($compliance->can('create', AuditLog::class));
        $this->assertFalse($compliance->can('update', $log));
        $this->assertFalse($compliance->can('delete', $log));
    }

    public function test_audit_log_model_prevents_updates_and_deletes(): void
    {
        $log = AuditLog::query()->create([
            'actor_type' => 'system',
            'actor_id' => '0',
            'actor_name' => 'system',
            'action' => 'system.immutable_check',
            'result' => 'success',
            'created_at' => now()->utc(),
        ]);

        $this->expectException(LogicException::class);
        $log->update(['action' => 'tampered']);
    }

    public function test_audit_log_model_prevents_deletion(): void
    {
        $log = AuditLog::query()->create([
            'actor_type' => 'system',
            'actor_id' => '0',
            'actor_name' => 'system',
            'action' => 'system.immutable_check',
            'result' => 'success',
            'created_at' => now()->utc(),
        ]);

        $this->expectException(LogicException::class);
        $log->delete();
    }

    private function createUserWithRole(StaffRole $staffRole, bool $withMfa, bool $isActive = true): User
    {
        $user = User::factory()->create([
            'is_active' => $isActive,
        ]);

        if ($withMfa) {
            $user->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');
        }

        $role = Role::query()->where('slug', $staffRole->value)->firstOrFail();
        $user->roles()->attach($role->getKey());

        return $user->fresh('roles');
    }
}
