<?php

namespace Database\Seeders;

use App\Enums\StaffRole;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\AdminLocale;
use Illuminate\Database\Seeder;

class RbacSeeder extends Seeder
{
    /**
     * Seed system roles, permissions, and ensure the primary admin holds Owner role.
     */
    public function run(): void
    {
        $permissionDefinitions = [
            ['slug' => 'dashboard.view', 'name' => '查看运营总览', 'group' => 'dashboard', 'description' => '访问 Dashboard 核心数据卡片、Bot 在线状态与近 24 小时异常审计'],
            ['slug' => 'bot.manage', 'name' => '触发 Bot 全量同步与管控', 'group' => 'bot', 'description' => '在后台手动触发 Discord 频道、身份组与成员全量同步'],
            ['slug' => 'partners.view', 'name' => '查看合作伙伴成员', 'group' => 'partners', 'description' => '查看伙伴成员档案、等级映射规则及认证记录'],
            ['slug' => 'partners.manage', 'name' => '管理合作伙伴与认证', 'group' => 'partners', 'description' => '调整伙伴等级、审批认证状态并向 Discord 同步身份组'],
            ['slug' => 'channels.view', 'name' => '查看频道与身份组镜像', 'group' => 'channels', 'description' => '查看 Discord 频道结构、权限规则及身份组镜像'],
            ['slug' => 'channels.manage', 'name' => '管理频道访问权限', 'group' => 'channels', 'description' => '配置各等级对频道的可读/可写权限并同步至 Discord'],
            ['slug' => 'moderation.view', 'name' => '查看风控规则与常规违规', 'group' => 'moderation', 'description' => '查看自动风控规则、敏感词/域名黑名单、白名单与违规事件'],
            ['slug' => 'moderation.manage', 'name' => '管理风控与人工复核', 'group' => 'moderation', 'description' => '增删风控规则与黑白名单、复核违规事件并解除成员禁言'],
            ['slug' => 'compliance.view', 'name' => '查看合规升级案件', 'group' => 'compliance', 'description' => '查看高风险合规升级事件证据及合规专用工单'],
            ['slug' => 'compliance.manage', 'name' => '处置合规升级案件', 'group' => 'compliance', 'description' => '配置合规升级告警频道、处置合规事件并回复合规专用工单'],
            ['slug' => 'ai.view', 'name' => '查看 AI 知识库与问答记录', 'group' => 'ai', 'description' => '浏览 FAQ 知识库、文档切片索引状态及历史 AI 问答明细'],
            ['slug' => 'ai.manage', 'name' => '管理知识库与 AI 模型配置', 'group' => 'ai', 'description' => '维护知识库、上传审核 FAQ 文档并配置 LLM 接口与系统提示词'],
            ['slug' => 'tickets.view', 'name' => '查看普通客服工单', 'group' => 'tickets', 'description' => '查看非合规类客服支援工单及工单分类配置'],
            ['slug' => 'tickets.manage', 'name' => '处理与回复客服工单', 'group' => 'tickets', 'description' => '创建、分配、流转普通客服工单并在后台或 Discord 线程回复'],
            ['slug' => 'content.view', 'name' => '查看公告排程与研讨会', 'group' => 'content', 'description' => '查看消息模板、定时公告排程及 Webinar 活动与签到记录'],
            ['slug' => 'content.manage', 'name' => '发布公告与管理 Webinar', 'group' => 'content', 'description' => '编辑消息模板、发送/置顶定时公告、管理 Webinar 并发布回顾'],
            ['slug' => 'analytics.view', 'name' => '查看运营数据报表', 'group' => 'analytics', 'description' => '查看每日活跃明细（DAU）与月度运营报告数据'],
            ['slug' => 'analytics.export', 'name' => '生成与导出月度报告', 'group' => 'analytics', 'description' => '生成/刷新月度运营报告并导出 CSV（Excel）与 Markdown 文件'],
            ['slug' => 'staff.view', 'name' => '查看后台员工账号', 'group' => 'security', 'description' => '查看后台员工账号列表、启用状态及绑定的 Discord ID'],
            ['slug' => 'staff.manage', 'name' => '管理员工账号与分配角色', 'group' => 'security', 'description' => '新建或编辑员工账号、绑定 Discord ID、启停账号及分配角色'],
            ['slug' => 'roles.view', 'name' => '查看角色与权限矩阵', 'group' => 'security', 'description' => '查看系统角色与各自定义角色的权限分配矩阵'],
            ['slug' => 'roles.manage', 'name' => '管理角色与权限分配', 'group' => 'security', 'description' => '创建自定义角色并调整工作角色的权限配置'],
            ['slug' => 'audit.view', 'name' => '查看安全审计日志', 'group' => 'security', 'description' => '只读审计后台登录、权限变更、风控与内部 API 异常操作流水'],
        ];

        $permissionsBySlug = [];
        foreach ($permissionDefinitions as $definition) {
            $permission = Permission::query()->updateOrCreate(
                ['slug' => $definition['slug']],
                [
                    'name' => $definition['name'],
                    'group' => $definition['group'],
                    'description' => $definition['description'],
                ],
            );
            $permissionsBySlug[$permission->slug] = $permission->getKey();
        }

        foreach (StaffRole::cases() as $staffRole) {
            $role = Role::query()->updateOrCreate(
                ['slug' => $staffRole->value],
                [
                    'name' => $staffRole->label(AdminLocale::DEFAULT),
                    'description' => $staffRole->description(AdminLocale::DEFAULT),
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
