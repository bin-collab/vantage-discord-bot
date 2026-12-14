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
            Stat::make(__('admin.widgets.operational.active_partners'), (string) $activePartners)
                ->description(__('admin.widgets.operational.active_partners_desc'))
                ->color('primary'),
            Stat::make(__('admin.widgets.operational.open_tickets'), (string) $openTickets)
                ->description(__('admin.widgets.operational.open_tickets_desc'))
                ->color($openTickets > 0 ? 'warning' : 'success'),
            Stat::make(__('admin.widgets.operational.ai_questions_today'), (string) $aiQuestionsToday)
                ->description(__('admin.widgets.operational.ai_questions_today_desc'))
                ->color('info'),
            Stat::make(__('admin.widgets.operational.upcoming_webinars'), (string) $upcomingWebinars)
                ->description(__('admin.widgets.operational.upcoming_webinars_desc'))
                ->color('success'),
        ];
    }
}
