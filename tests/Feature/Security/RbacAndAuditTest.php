<?php

namespace Tests\Feature\Security;

use App\Enums\StaffRole;
use App\Filament\Resources\Roles\Pages\ListRoles;
use App\Filament\Resources\Roles\RoleResource;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Models\AuditLog;
use App\Models\Partner;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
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

        $this->assertFalse($admin->can('view', $owner));
        $this->assertFalse($admin->can('update', $owner));
        $this->assertFalse($admin->can('delete', $owner));
        $this->assertTrue($owner->can('update', $admin));

        $this->actingAs($admin)
            ->get("/admin/users/{$owner->getKey()}/edit")
            ->assertNotFound();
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

    public function test_role_edit_page_groups_permissions_by_module_and_manage_implies_view(): void
    {
        $owner = $this->createUserWithRole(StaffRole::Owner, withMfa: false);
        $adminRole = Role::query()->where('slug', StaffRole::Admin->value)->firstOrFail();
        $ownerRole = Role::query()->where('slug', StaffRole::Owner->value)->firstOrFail();

        $this->actingAs($owner)
            ->get("/admin/roles/{$adminRole->getKey()}/edit")
            ->assertOk()
            ->assertSee('合作伙伴管理')
            ->assertSee('风控与合规管理')
            ->assertSee('系统设置与安全审计')
            ->assertSee('partners.view');

        $admin = $this->createUserWithRole(StaffRole::Admin, withMfa: false);
        $this->actingAs($admin)
            ->get("/admin/roles/{$ownerRole->getKey()}/edit")
            ->assertNotFound();

        $this->actingAs($admin)
            ->get('/admin/roles')
            ->assertOk()
            ->assertDontSee('最高管理员 (Owner)');

        $this->actingAs($admin)
            ->get('/admin/users')
            ->assertOk()
            ->assertDontSee($owner->email);

        $this->actingAs($admin)
            ->get('/admin/users/create')
            ->assertOk()
            ->assertDontSee('Owner 最高权限角色仅允许现有 Owner 分配');

        $ownerLog = AuditLog::query()->create([
            'actor_type' => 'user',
            'actor_id' => (string) $owner->getKey(),
            'actor_name' => $owner->email,
            'action' => 'role.updated',
            'resource_type' => Role::class,
            'resource_id' => (string) $adminRole->getKey(),
            'result' => 'success',
            'created_at' => now()->utc(),
        ]);

        $adminLog = AuditLog::query()->create([
            'actor_type' => 'user',
            'actor_id' => (string) $admin->getKey(),
            'actor_name' => $admin->email,
            'action' => 'staff.created',
            'resource_type' => User::class,
            'resource_id' => '9999',
            'result' => 'success',
            'created_at' => now()->utc(),
        ]);

        $this->assertFalse($admin->can('view', $ownerLog));
        $this->assertTrue($admin->can('view', $adminLog));

        $this->actingAs($admin)
            ->get('/admin/audit-logs')
            ->assertOk()
            ->assertDontSee($owner->email)
            ->assertSee($admin->email);

        $this->actingAs($admin)
            ->get("/admin/audit-logs/{$ownerLog->getKey()}")
            ->assertNotFound();

        $manageOnlyRole = Role::query()->create([
            'name' => 'Custom Partner Manager',
            'slug' => 'custom_partner_manager',
            'is_system' => false,
        ]);
        $partnersManageId = Permission::query()->where('slug', 'partners.manage')->value('id');
        $manageOnlyRole->permissions()->sync([$partnersManageId]);

        $customUser = User::factory()->create(['is_active' => true]);
        $customUser->roles()->attach($manageOnlyRole->getKey());

        $this->assertTrue($customUser->fresh('roles')->can('viewAny', Partner::class));
        $this->actingAs($customUser)
            ->get('/admin/partners')
            ->assertOk();
    }

    public function test_non_owner_cannot_see_or_assign_ungranted_permissions_or_higher_roles(): void
    {
        $adminRole = Role::query()->where('slug', StaffRole::Admin->value)->firstOrFail();
        $complianceRole = Role::query()->where('slug', StaffRole::Compliance->value)->firstOrFail();
        $analystRole = Role::query()->where('slug', StaffRole::Analyst->value)->firstOrFail();

        $rolesManageId = Permission::query()->where('slug', 'roles.manage')->value('id');
        $removedIds = Permission::query()
            ->whereIn('slug', ['partners.view', 'partners.manage', 'channels.view', 'channels.manage'])
            ->pluck('id')
            ->all();

        $remainingIds = $adminRole->permissions()
            ->whereNotIn('permissions.id', $removedIds)
            ->pluck('permissions.id')
            ->all();
        $adminRole->permissions()->sync(array_values(array_unique([...$remainingIds, $rolesManageId])));

        $admin = $this->createUserWithRole(StaffRole::Admin, withMfa: false);

        $this->assertFalse($admin->canDelegateRole($complianceRole));
        $this->assertTrue($admin->canDelegateRole($analystRole));

        $this->actingAs($admin)
            ->get("/admin/roles/{$adminRole->getKey()}/edit")
            ->assertOk()
            ->assertSee('moderation.view')
            ->assertDontSee('合作伙伴管理')
            ->assertDontSee('社群与频道管理')
            ->assertDontSee('partners.view')
            ->assertDontSee('channels.view')
            ->assertDontSee('compliance.view')
            ->assertDontSee('roles.manage');

        $this->actingAs($admin)
            ->get('/admin/roles')
            ->assertOk()
            ->assertDontSee('合规专员 (Compliance)')
            ->assertSee('数据分析师 (Analyst)');

        $this->actingAs($admin)
            ->get('/admin/users/create')
            ->assertOk()
            ->assertDontSee('合规专员 (Compliance)');

        Livewire::actingAs($admin)
            ->test(CreateUser::class)
            ->fillForm([
                'name' => 'Blocked Escalation',
                'email' => 'blocked@example.com',
                'password' => 'password123',
                'is_active' => true,
                'roles' => [$complianceRole->getKey()],
            ])
            ->call('create')
            ->assertHasErrors();

        Livewire::actingAs($admin)
            ->test(CreateUser::class)
            ->fillForm([
                'name' => 'Allowed Analyst',
                'email' => 'analyst.created@example.com',
                'password' => 'password123',
                'is_active' => true,
                'roles' => [$analystRole->getKey()],
            ])
            ->call('create')
            ->assertHasNoErrors();

        $this->assertDatabaseMissing('users', ['email' => 'blocked@example.com']);
        $this->assertDatabaseHas('users', ['email' => 'analyst.created@example.com']);

        $forgedPayload = [
            'permissions_group_partners' => $removedIds,
            'permissions_group_overview' => [
                Permission::query()->where('slug', 'dashboard.view')->value('id'),
            ],
        ];
        $extracted = RoleResource::extractSelectedPermissionIds($forgedPayload, $admin);
        foreach ($removedIds as $removedId) {
            $this->assertNotContains($removedId, $extracted);
        }
    }

    public function test_non_owner_roles_can_be_deleted_from_list_only_when_unassigned_and_owner_stays_protected(): void
    {
        $owner = $this->createUserWithRole(StaffRole::Owner, withMfa: false);
        $ownerRole = Role::query()->where('slug', StaffRole::Owner->value)->firstOrFail();
        $moderatorRole = Role::query()->where('slug', StaffRole::Moderator->value)->firstOrFail();

        $this->assertFalse($owner->can('delete', $ownerRole));
        $this->assertTrue($owner->can('delete', $moderatorRole));

        $customRole = Role::query()->create([
            'name' => 'Temporary Reviewer',
            'slug' => 'temp_reviewer',
            'is_system' => false,
        ]);

        $assignedUser = User::factory()->create(['is_active' => true]);
        $assignedUser->roles()->attach($customRole->getKey());

        $this->assertTrue($owner->can('delete', $customRole));

        Livewire::actingAs($owner)
            ->test(ListRoles::class)
            ->callTableAction('delete', $customRole);

        $this->assertDatabaseHas('roles', ['id' => $customRole->getKey()]);

        $assignedUser->roles()->detach($customRole->getKey());

        Livewire::actingAs($owner)
            ->test(ListRoles::class)
            ->callTableAction('delete', $customRole)
            ->callTableAction('delete', $moderatorRole);

        $this->assertDatabaseMissing('roles', ['id' => $customRole->getKey()]);
        $this->assertDatabaseMissing('roles', ['id' => $moderatorRole->getKey()]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'role.deleted',
            'resource_id' => (string) $customRole->getKey(),
        ]);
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
