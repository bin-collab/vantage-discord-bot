<?php

namespace Database\Seeders;

use App\Enums\StaffRole;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

class RbacSeeder extends Seeder
{
    /**
     * Seed system roles, permissions, and ensure the primary admin holds Owner role.
     */
    public function run(): void
    {
        $permissionDefinitions = [
            ['slug' => 'dashboard.view', 'name' => '查看运营总览', 'group' => 'dashboard'],
            ['slug' => 'partners.view', 'name' => '查看合作伙伴成员', 'group' => 'partners'],
            ['slug' => 'partners.manage', 'name' => '管理合作伙伴等级与验证', 'group' => 'partners'],
            ['slug' => 'channels.view', 'name' => '查看频道与权限映射', 'group' => 'channels'],
            ['slug' => 'channels.manage', 'name' => '管理频道与同步配置', 'group' => 'channels'],
            ['slug' => 'moderation.view', 'name' => '查看风控规则与违规事件', 'group' => 'moderation'],
            ['slug' => 'moderation.manage', 'name' => '管理风控规则与人工复核', 'group' => 'moderation'],
            ['slug' => 'compliance.view', 'name' => '查看合规升级案件', 'group' => 'compliance'],
            ['slug' => 'compliance.manage', 'name' => '处置合规升级案件', 'group' => 'compliance'],
            ['slug' => 'ai.view', 'name' => '查看 AI 知识库与问答记录', 'group' => 'ai'],
            ['slug' => 'ai.manage', 'name' => '管理 FAQ 知识库与 AI 配置', 'group' => 'ai'],
            ['slug' => 'tickets.view', 'name' => '查看客服工单', 'group' => 'tickets'],
            ['slug' => 'tickets.manage', 'name' => '处理与分配客服工单', 'group' => 'tickets'],
            ['slug' => 'content.view', 'name' => '查看公告排程与 Webinar', 'group' => 'content'],
            ['slug' => 'content.manage', 'name' => '管理公告排程与 Webinar', 'group' => 'content'],
            ['slug' => 'analytics.view', 'name' => '查看运营数据报表', 'group' => 'analytics'],
            ['slug' => 'analytics.export', 'name' => '导出数据报表', 'group' => 'analytics'],
            ['slug' => 'staff.view', 'name' => '查看后台员工账号', 'group' => 'security'],
            ['slug' => 'staff.manage', 'name' => '管理后台员工与角色分配', 'group' => 'security'],
            ['slug' => 'roles.view', 'name' => '查看角色与权限矩阵', 'group' => 'security'],
            ['slug' => 'audit.view', 'name' => '查看安全审计日志', 'group' => 'security'],
            ['slug' => 'bot.manage', 'name' => '管理 Discord Bot 配置与同步', 'group' => 'bot'],
        ];

        $permissionsBySlug = [];
        foreach ($permissionDefinitions as $definition) {
            $permission = Permission::query()->updateOrCreate(
                ['slug' => $definition['slug']],
                [
                    'name' => $definition['name'],
                    'group' => $definition['group'],
                ],
            );
            $permissionsBySlug[$permission->slug] = $permission->getKey();
        }

        foreach (StaffRole::cases() as $staffRole) {
            $role = Role::query()->updateOrCreate(
                ['slug' => $staffRole->value],
                [
                    'name' => $staffRole->label(),
                    'description' => $staffRole->description(),
                    'is_system' => true,
                ],
            );

            $defaultPermissions = $staffRole->defaultPermissions();
            if ($defaultPermissions === ['*']) {
                $role->permissions()->sync(array_values($permissionsBySlug));
            } else {
                $permissionIds = array_values(array_filter(array_map(
                    static fn (string $slug): ?int => $permissionsBySlug[$slug] ?? null,
                    $defaultPermissions,
                )));
                $role->permissions()->sync($permissionIds);
            }
        }

        $ownerRole = Role::query()->where('slug', StaffRole::Owner->value)->first();
        if ($ownerRole !== null) {
            $primaryAdmin = User::query()->where('email', 'admin@example.com')->first()
                ?? User::query()->orderBy('id')->first();

            if ($primaryAdmin !== null && ! $primaryAdmin->roles()->exists()) {
                $primaryAdmin->roles()->syncWithoutDetaching([$ownerRole->getKey()]);
            }
        }
    }
}
