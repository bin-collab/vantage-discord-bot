<?php

namespace App\Enums;

enum StaffRole: string
{
    case Owner = 'owner';
    case Admin = 'admin';
    case Moderator = 'moderator';
    case Support = 'support';
    case Marketing = 'marketing';
    case Analyst = 'analyst';
    case Compliance = 'compliance';

    public function label(): string
    {
        return match ($this) {
            self::Owner => '最高管理员 (Owner)',
            self::Admin => '系统管理员 (Admin)',
            self::Moderator => '社群审核员 (Moderator)',
            self::Support => '客服支援专员 (Support)',
            self::Marketing => '市场运营 (Marketing)',
            self::Analyst => '数据分析师 (Analyst)',
            self::Compliance => '合规专员 (Compliance)',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Owner => '最高权限，由项目方掌握，禁止外部员工修改或移除。',
            self::Admin => '负责日常系统配置与员工管理，无权修改或移除 Owner 控制权。',
            self::Moderator => '负责社群审核、违规处理与成员发送限制。',
            self::Support => '负责内部 FAQ 维护、工单处理与人工回复。',
            self::Marketing => '负责内容排程、公告发布与网络研讨会运营。',
            self::Analyst => '只读访问运营统计与月度数据报表。',
            self::Compliance => '受控访问合规案件、违规证据与升级工单。',
        };
    }

    /**
     * @return list<string>
     */
    public function defaultPermissions(): array
    {
        return match ($this) {
            self::Owner => ['*'],
            self::Admin => [
                'dashboard.view',
                'partners.view',
                'partners.manage',
                'channels.view',
                'channels.manage',
                'moderation.view',
                'moderation.manage',
                'ai.view',
                'ai.manage',
                'tickets.view',
                'tickets.manage',
                'content.view',
                'content.manage',
                'analytics.view',
                'analytics.export',
                'staff.view',
                'staff.manage',
                'roles.view',
                'audit.view',
                'bot.manage',
            ],
            self::Moderator => [
                'dashboard.view',
                'partners.view',
                'channels.view',
                'moderation.view',
                'moderation.manage',
            ],
            self::Support => [
                'dashboard.view',
                'partners.view',
                'ai.view',
                'ai.manage',
                'tickets.view',
                'tickets.manage',
            ],
            self::Marketing => [
                'dashboard.view',
                'channels.view',
                'content.view',
                'content.manage',
                'analytics.view',
            ],
            self::Analyst => [
                'dashboard.view',
                'analytics.view',
                'analytics.export',
            ],
            self::Compliance => [
                'dashboard.view',
                'moderation.view',
                'moderation.manage',
                'compliance.view',
                'compliance.manage',
                'tickets.view',
                'audit.view',
            ],
        };
    }
}
