<?php

namespace App\Filament\Resources\MonthlyReports\Pages;

use App\Filament\Resources\MonthlyReports\MonthlyReportResource;
use App\Models\MonthlyReport;
use App\Models\User;
use App\Services\Analytics\AnalyticsService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ViewMonthlyReport extends ViewRecord
{
    protected static string $resource = MonthlyReportResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('refreshReport')
                ->label('刷新最新数据')
                ->icon(Heroicon::OutlinedArrowPath)
                ->visible(function (): bool {
                    $user = auth()->user();

                    return $user instanceof User && $user->hasPermission('analytics.export');
                })
                ->action(function (): void {
                    /** @var MonthlyReport $report */
                    $report = $this->record;
                    /** @var User|null $actor */
                    $actor = auth()->user();

                    app(AnalyticsService::class)->generateMonthlyReport(
                        month: $report->report_month,
                        server: $report->server,
                        actor: $actor,
                    );

                    $this->record->refresh();
                    $this->refreshFormData([
                        'mau',
                        'avg_dau',
                        'new_members',
                        'messages_count',
                        'avg_first_response_minutes',
                        'avg_resolution_minutes',
                        'ai_questions_count',
                        'ai_escalation_rate',
                        'webinars_count',
                        'webinar_registrations_count',
                        'webinar_attendances_count',
                        'webinar_attendance_rate',
                        'moderation_events_count',
                        'top_faqs_json',
                        'unresolved_questions_json',
                        'channel_breakdown_json',
                        'generated_at',
                    ]);

                    Notification::make()->title('月度报告数据已刷新')->success()->send();
                }),
            Action::make('exportCsv')
                ->label('导出 CSV (Excel)')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->visible(function (): bool {
                    $user = auth()->user();

                    return $user instanceof User && $user->hasPermission('analytics.export');
                })
                ->action(function (): StreamedResponse {
                    /** @var MonthlyReport $report */
                    $report = $this->record;
                    /** @var User|null $actor */
                    $actor = auth()->user();
                    $csv = app(AnalyticsService::class)->buildCsvExport($report, $actor);

                    return response()->streamDownload(
                        static function () use ($csv): void {
                            echo $csv;
                        },
                        "pcms-monthly-report-{$report->report_month}.csv",
                        ['Content-Type' => 'text/csv; charset=UTF-8'],
                    );
                }),
            Action::make('exportMarkdown')
                ->label('导出报告 (Markdown)')
                ->icon(Heroicon::OutlinedDocumentText)
                ->visible(function (): bool {
                    $user = auth()->user();

                    return $user instanceof User && $user->hasPermission('analytics.export');
                })
                ->action(function (): StreamedResponse {
                    /** @var MonthlyReport $report */
                    $report = $this->record;
                    /** @var User|null $actor */
                    $actor = auth()->user();
                    $md = app(AnalyticsService::class)->buildMarkdownExport($report, $actor);

                    return response()->streamDownload(
                        static function () use ($md): void {
                            echo $md;
                        },
                        "pcms-monthly-report-{$report->report_month}.md",
                        ['Content-Type' => 'text/markdown; charset=UTF-8'],
                    );
                }),
        ];
    }
}
