<?php

namespace App\Services\Analytics;

use App\Enums\AiDecisionType;
use App\Models\ActivityEvent;
use App\Models\AiConversation;
use App\Models\DailyAnalytic;
use App\Models\DiscordChannel;
use App\Models\DiscordServer;
use App\Models\ModerationEvent;
use App\Models\MonthlyReport;
use App\Models\Partner;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Webinar;
use App\Models\WebinarAttendance;
use App\Models\WebinarRegistration;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Carbon;

class AnalyticsService
{
    public function __construct(public AuditLogger $auditLogger) {}

    public function aggregateDay(Carbon $date, ?DiscordServer $server = null): DailyAnalytic
    {
        $resolvedServer = $server ?? DiscordServer::query()->where('is_active', true)->first();
        $serverId = $resolvedServer?->getKey();
        $start = $date->copy()->utc()->startOfDay();
        $end = $date->copy()->utc()->endOfDay();

        $dau = ActivityEvent::query()
            ->when($serverId !== null, fn ($q) => $q->where('server_id', $serverId))
            ->whereBetween('occurred_at', [$start, $end])
            ->distinct('discord_user_id')
            ->count('discord_user_id');

        $messagesCount = ActivityEvent::query()
            ->when($serverId !== null, fn ($q) => $q->where('server_id', $serverId))
            ->where('event_type', 'message_created')
            ->whereBetween('occurred_at', [$start, $end])
            ->count();

        $newMembers = Partner::query()
            ->when($serverId !== null, fn ($q) => $q->where('server_id', $serverId))
            ->whereBetween('joined_at', [$start, $end])
            ->count();

        $aiQuery = AiConversation::query()
            ->when($serverId !== null, fn ($q) => $q->where('server_id', $serverId))
            ->whereBetween('created_at', [$start, $end]);

        $aiQuestionsCount = (clone $aiQuery)->count();
        $aiEscalatedCount = (clone $aiQuery)->whereIn('decision_type', [
            AiDecisionType::EscalatedAccountIssue->value,
            AiDecisionType::EscalatedLowConfidence->value,
        ])->count();

        $ticketsCreated = Ticket::query()
            ->when($serverId !== null, fn ($q) => $q->where('server_id', $serverId))
            ->whereBetween('created_at', [$start, $end])
            ->get(['created_at', 'first_response_at']);

        $avgFrtMinutes = $this->averageDurationMinutes(
            $ticketsCreated->filter(fn (Ticket $t): bool => $t->first_response_at !== null)
                ->map(fn (Ticket $t): float => $t->created_at->diffInSeconds($t->first_response_at) / 60)
                ->all(),
        );

        $moderationCount = ModerationEvent::query()
            ->when($serverId !== null, fn ($q) => $q->where('server_id', $serverId))
            ->whereBetween('created_at', [$start, $end])
            ->count();

        $values = [
            'dau' => $dau,
            'new_members' => $newMembers,
            'messages_count' => $messagesCount,
            'ai_questions_count' => $aiQuestionsCount,
            'ai_escalated_count' => $aiEscalatedCount,
            'tickets_created_count' => $ticketsCreated->count(),
            'avg_first_response_minutes' => $avgFrtMinutes,
            'moderation_events_count' => $moderationCount,
        ];

        $existing = DailyAnalytic::query()
            ->where('server_id', $serverId)
            ->whereDate('metric_date', $start->toDateString())
            ->first();

        if ($existing !== null) {
            $existing->forceFill($values)->save();

            return $existing;
        }

        return DailyAnalytic::query()->create([
            'server_id' => $serverId,
            'metric_date' => $start->toDateString(),
            ...$values,
        ]);
    }

    public function generateMonthlyReport(string $month, ?DiscordServer $server = null, ?User $actor = null): MonthlyReport
    {
        $resolvedServer = $server ?? DiscordServer::query()->where('is_active', true)->first();
        $serverId = $resolvedServer?->getKey();
        $start = Carbon::createFromFormat('Y-m', $month, 'UTC')->startOfMonth();
        $end = $start->copy()->endOfMonth();

        $mau = ActivityEvent::query()
            ->when($serverId !== null, fn ($q) => $q->where('server_id', $serverId))
            ->whereBetween('occurred_at', [$start, $end])
            ->distinct('discord_user_id')
            ->count('discord_user_id');

        $dailyCounts = ActivityEvent::query()
            ->when($serverId !== null, fn ($q) => $q->where('server_id', $serverId))
            ->whereBetween('occurred_at', [$start, $end])
            ->selectRaw('DATE(occurred_at) as metric_day, COUNT(DISTINCT discord_user_id) as dau_count')
            ->groupByRaw('DATE(occurred_at)')
            ->pluck('dau_count');

        $avgDau = $dailyCounts->isNotEmpty() ? round((float) $dailyCounts->avg(), 2) : 0.0;

        $channelCounts = ActivityEvent::query()
            ->when($serverId !== null, fn ($q) => $q->where('server_id', $serverId))
            ->where('event_type', 'message_created')
            ->whereBetween('occurred_at', [$start, $end])
            ->selectRaw('channel_id, COUNT(*) as messages_count')
            ->groupBy('channel_id')
            ->orderByDesc('messages_count')
            ->get();

        $messagesCount = (int) $channelCounts->sum('messages_count');

        $channelNames = DiscordChannel::query()
            ->when($serverId !== null, fn ($q) => $q->where('server_id', $serverId))
            ->pluck('name', 'channel_id')
            ->all();

        $channelBreakdown = $channelCounts
            ->map(fn ($row): array => [
                'channel_id' => (string) $row->channel_id,
                'channel_name' => $channelNames[(string) $row->channel_id] ?? (string) $row->channel_id,
                'messages_count' => (int) $row->messages_count,
            ])
            ->values()
            ->all();

        $newMembers = Partner::query()
            ->when($serverId !== null, fn ($q) => $q->where('server_id', $serverId))
            ->whereBetween('joined_at', [$start, $end])
            ->count();

        $tickets = Ticket::query()
            ->when($serverId !== null, fn ($q) => $q->where('server_id', $serverId))
            ->whereBetween('created_at', [$start, $end])
            ->get(['created_at', 'first_response_at', 'resolved_at']);

        $avgFrtMinutes = $this->averageDurationMinutes(
            $tickets->filter(fn (Ticket $t): bool => $t->first_response_at !== null)
                ->map(fn (Ticket $t): float => $t->created_at->diffInSeconds($t->first_response_at) / 60)
                ->all(),
        );

        $avgResolutionMinutes = $this->averageDurationMinutes(
            $tickets->filter(fn (Ticket $t): bool => $t->resolved_at !== null)
                ->map(fn (Ticket $t): float => $t->created_at->diffInSeconds($t->resolved_at) / 60)
                ->all(),
        );

        $aiConversations = AiConversation::query()
            ->when($serverId !== null, fn ($q) => $q->where('server_id', $serverId))
            ->whereBetween('created_at', [$start, $end])
            ->get(['question', 'decision_type', 'sources_json']);

        $aiTotal = $aiConversations->count();
        $aiEscalated = $aiConversations->filter(fn (AiConversation $c): bool => in_array($c->decision_type, [
            AiDecisionType::EscalatedAccountIssue,
            AiDecisionType::EscalatedLowConfidence,
        ], true))->count();
        $aiEscalationRate = $aiTotal > 0 ? round(($aiEscalated / $aiTotal) * 100, 2) : null;

        $faqCounts = [];
        $unresolvedCounts = [];
        foreach ($aiConversations as $conv) {
            foreach ($conv->sources_json ?? [] as $source) {
                $faqCounts[$source] = ($faqCounts[$source] ?? 0) + 1;
            }
            if ($conv->decision_type === AiDecisionType::EscalatedLowConfidence) {
                $q = trim($conv->question);
                $unresolvedCounts[$q] = ($unresolvedCounts[$q] ?? 0) + 1;
            }
        }
        arsort($faqCounts);
        arsort($unresolvedCounts);

        $topFaqs = collect($faqCounts)
            ->take(10)
            ->map(fn (int $count, string $title): array => ['title' => $title, 'hits' => $count])
            ->values()
            ->all();

        $unresolvedQuestions = collect($unresolvedCounts)
            ->take(10)
            ->map(fn (int $count, string $question): array => ['question' => $question, 'count' => $count])
            ->values()
            ->all();

        $webinarIds = Webinar::query()
            ->when($serverId !== null, fn ($q) => $q->where('server_id', $serverId))
            ->whereBetween('start_at', [$start, $end])
            ->pluck('id');

        $registrationsCount = $webinarIds->isNotEmpty()
            ? WebinarRegistration::query()->whereIn('webinar_id', $webinarIds)->count()
            : 0;
        $attendancesCount = $webinarIds->isNotEmpty()
            ? WebinarAttendance::query()->whereIn('webinar_id', $webinarIds)->where('attended', true)->count()
            : 0;
        $webinarAttendanceRate = $registrationsCount > 0
            ? round(($attendancesCount / $registrationsCount) * 100, 2)
            : null;

        $moderationEventsCount = ModerationEvent::query()
            ->when($serverId !== null, fn ($q) => $q->where('server_id', $serverId))
            ->whereBetween('created_at', [$start, $end])
            ->count();

        $report = MonthlyReport::query()->updateOrCreate(
            [
                'server_id' => $serverId,
                'report_month' => $month,
            ],
            [
                'timezone' => 'UTC',
                'mau' => $mau,
                'avg_dau' => $avgDau,
                'new_members' => $newMembers,
                'messages_count' => $messagesCount,
                'avg_first_response_minutes' => $avgFrtMinutes,
                'avg_resolution_minutes' => $avgResolutionMinutes,
                'ai_questions_count' => $aiTotal,
                'ai_escalation_rate' => $aiEscalationRate,
                'webinars_count' => $webinarIds->count(),
                'webinar_registrations_count' => $registrationsCount,
                'webinar_attendances_count' => $attendancesCount,
                'webinar_attendance_rate' => $webinarAttendanceRate,
                'moderation_events_count' => $moderationEventsCount,
                'top_faqs_json' => $topFaqs,
                'unresolved_questions_json' => $unresolvedQuestions,
                'channel_breakdown_json' => $channelBreakdown,
                'generated_by' => $actor?->getKey(),
                'generated_at' => now()->utc(),
            ],
        );

        $this->auditLogger->record(
            action: 'analytics.monthly_report_generated',
            resourceType: MonthlyReport::class,
            resourceId: (string) $report->getKey(),
            after: [
                'report_month' => $month,
                'mau' => $mau,
                'messages_count' => $messagesCount,
            ],
            actor: $actor,
            actorType: $actor !== null ? 'user' : 'system',
        );

        return $report;
    }

    public function buildCsvExport(MonthlyReport $report, ?User $actor = null): string
    {
        $this->auditLogger->record(
            action: 'analytics.report_exported',
            resourceType: MonthlyReport::class,
            resourceId: (string) $report->getKey(),
            after: ['format' => 'csv', 'report_month' => $report->report_month],
            actor: $actor,
        );

        $rows = [
            ['指标', '数值', '统计口径说明'],
            ['报告月份', $report->report_month, 'UTC 月度周期'],
            ['月活跃成员数 (MAU)', (string) $report->mau, '当月至少产生一次有效活动的去重成员数'],
            ['日均活跃成员数 (Avg DAU)', (string) $report->avg_dau, '当月每日去重活跃成员均值'],
            ['新增伙伴成员数', (string) $report->new_members, 'joined_at 落入当月'],
            ['总消息量', (string) $report->messages_count, '社群消息事件总数'],
            ['平均首次响应时间 (分钟)', $report->avg_first_response_minutes !== null ? (string) $report->avg_first_response_minutes : '-', '工单创建至首次人工回复'],
            ['平均解决时间 (分钟)', $report->avg_resolution_minutes !== null ? (string) $report->avg_resolution_minutes : '-', '工单创建至标记已解决'],
            ['AI FAQ 问答量', (string) $report->ai_questions_count, '当月 AI 助理交互总次数'],
            ['AI 转人工率 (%)', $report->ai_escalation_rate !== null ? "{$report->ai_escalation_rate}%" : '-', '转人工问题数 / AI 问题总数'],
            ['网络研讨会场次', (string) $report->webinars_count, '当月举行 Webinar 数量'],
            ['研讨会报名人数', (string) $report->webinar_registrations_count, '有效报名人次'],
            ['研讨会实际出席人数', (string) $report->webinar_attendances_count, '签到/导入核实出席人数'],
            ['研讨会出席率 (%)', $report->webinar_attendance_rate !== null ? "{$report->webinar_attendance_rate}%" : '-', '实际出席 / 报名人数'],
            ['风控拦截事件数', (string) $report->moderation_events_count, '自动审核触发事件总数'],
        ];

        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            return '';
        }

        fwrite($handle, "\xEF\xBB\xBF");
        foreach ($rows as $row) {
            fputcsv($handle, array_map(fn (string $cell): string => $this->sanitizeCsvCell($cell), $row));
        }
        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }

    public function buildMarkdownExport(MonthlyReport $report, ?User $actor = null): string
    {
        $this->auditLogger->record(
            action: 'analytics.report_exported',
            resourceType: MonthlyReport::class,
            resourceId: (string) $report->getKey(),
            after: ['format' => 'markdown', 'report_month' => $report->report_month],
            actor: $actor,
        );

        $lines = [
            "# Vantage 合作伙伴社群月度运营报告 ({$report->report_month})",
            '',
            "- **统计时区**: {$report->timezone}",
            '- **生成时间**: '.($report->generated_at?->toIso8601String() ?? '-'),
            '',
            '## 核心运营指标',
            '| 指标 | 数值 |',
            '| :--- | :--- |',
            "| 月活跃成员数 (MAU) | {$report->mau} |",
            "| 日均活跃成员数 (Avg DAU) | {$report->avg_dau} |",
            "| 新增成员数 | {$report->new_members} |",
            "| 社群消息总量 | {$report->messages_count} |",
            '| 平均首次响应时间 (FRT) | '.($report->avg_first_response_minutes !== null ? "{$report->avg_first_response_minutes} 分钟" : '-').' |',
            '| 平均工单解决时间 | '.($report->avg_resolution_minutes !== null ? "{$report->avg_resolution_minutes} 分钟" : '-').' |',
            "| AI FAQ 问答量 | {$report->ai_questions_count} |",
            '| AI 转人工率 | '.($report->ai_escalation_rate !== null ? "{$report->ai_escalation_rate}%" : '-').' |',
            "| 研讨会场次 / 报名 / 出席 | {$report->webinars_count} / {$report->webinar_registrations_count} / {$report->webinar_attendances_count} |",
            '| 研讨会出席率 | '.($report->webinar_attendance_rate !== null ? "{$report->webinar_attendance_rate}%" : '-').' |',
            "| 风控拦截事件数 | {$report->moderation_events_count} |",
            '',
            '## 热门常见问题 (Top FAQ)',
        ];

        foreach ($report->top_faqs_json ?? [] as $item) {
            $safeTitle = $this->escapeMarkdown((string) $item['title']);
            $lines[] = "- **{$safeTitle}**：命中 {$item['hits']} 次";
        }
        if (($report->top_faqs_json ?? []) === []) {
            $lines[] = '- 本月暂无命中记录';
        }

        $lines[] = '';
        $lines[] = '## 高频未命中问题（建议补充知识库）';
        foreach ($report->unresolved_questions_json ?? [] as $item) {
            $safeQuestion = $this->escapeMarkdown((string) $item['question']);
            $lines[] = "- {$safeQuestion}（{$item['count']} 次）";
        }
        if (($report->unresolved_questions_json ?? []) === []) {
            $lines[] = '- 暂无未命中聚类';
        }

        return implode("\n", $lines)."\n";
    }

    private function sanitizeCsvCell(string $value): string
    {
        if ($value === '' || $value === '-' || is_numeric($value)) {
            return $value;
        }

        if (preg_match('/^[=+\-@\t\r]/', $value) === 1) {
            return "'{$value}";
        }

        return $value;
    }

    private function escapeMarkdown(string $value): string
    {
        $singleLine = preg_replace('/[\r\n]+/', ' ', trim($value)) ?? '';

        return strtr($singleLine, [
            '\\' => '\\\\',
            '*' => '\\*',
            '_' => '\\_',
            '`' => '\\`',
            '[' => '\\[',
            ']' => '\\]',
            '<' => '&lt;',
            '>' => '&gt;',
            '#' => '\\#',
            '|' => '\\|',
        ]);
    }

    /**
     * @param  list<float>  $values
     */
    private function averageDurationMinutes(array $values): ?float
    {
        if ($values === []) {
            return null;
        }

        return round(array_sum($values) / count($values), 2);
    }
}
