<?php

namespace App\Filament\Widgets;

use App\Enums\MemberStatus;
use App\Enums\TicketStatus;
use App\Enums\WebinarStatus;
use App\Models\AiConversation;
use App\Models\Partner;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Webinar;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class OperationalOverviewWidget extends StatsOverviewWidget
{
    public static function canView(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->hasPermission('dashboard.view');
    }

    protected function getStats(): array
    {
        /** @var User|null $user */
        $user = auth()->user();

        $activePartners = Partner::query()
            ->where('member_status', MemberStatus::Active->value)
            ->count();

        $openTickets = Ticket::query()
            ->whereNotIn('status', [TicketStatus::Resolved->value, TicketStatus::Closed->value])
            ->when(
                ! ($user instanceof User && ($user->hasPermission('compliance.view') || $user->hasPermission('compliance.manage'))),
                fn ($q) => $q->whereHas('category', fn ($c) => $c->where('is_compliance_only', false)),
            )
            ->count();

        $aiQuestionsToday = AiConversation::query()
            ->where('created_at', '>=', now()->utc()->startOfDay())
            ->count();

        $upcomingWebinars = Webinar::query()
            ->whereIn('status', [WebinarStatus::Scheduled->value, WebinarStatus::Live->value])
            ->where('start_at', '>=', now()->utc()->subHours(2))
            ->count();

        return [
            Stat::make('活跃合作伙伴总数', (string) $activePartners)
                ->description('Discord 服务器在籍成员数')
                ->color('primary'),
            Stat::make('待处理工单', (string) $openTickets)
                ->description('按角色权限过滤的未关闭工单')
                ->color($openTickets > 0 ? 'warning' : 'success'),
            Stat::make('今日 AI FAQ 问答', (string) $aiQuestionsToday)
                ->description('基于已批准内部知识库响应')
                ->color('info'),
            Stat::make('待举行 Webinar', (string) $upcomingWebinars)
                ->description('已排程或正在进行中的研讨会')
                ->color('success'),
        ];
    }
}
