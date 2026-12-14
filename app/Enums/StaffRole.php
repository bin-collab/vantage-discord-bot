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

    public function label(?string $locale = null): string
    {
        return __('enums.staff_role.label.'.$this->value, [], $locale);
    }

    public function description(?string $locale = null): string
    {
        return __('enums.staff_role.description.'.$this->value, [], $locale);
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
