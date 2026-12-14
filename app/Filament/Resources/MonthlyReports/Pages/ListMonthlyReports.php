<?php

namespace App\Filament\Resources\MonthlyReports\Pages;

use App\Filament\Resources\MonthlyReports\MonthlyReportResource;
use App\Models\User;
use App\Services\Analytics\AnalyticsService;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListMonthlyReports extends ListRecords
{
    protected static string $resource = MonthlyReportResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('generateReport')
                ->label(__('analytics.monthly.actions.generate_report'))
                ->icon(Heroicon::OutlinedDocumentChartBar)
                ->visible(function (): bool {
                    $user = auth()->user();

                    return $user instanceof User && $user->hasPermission('analytics.export');
                })
                ->fillForm(fn (): array => [
                    'month' => now()->utc()->format('Y-m'),
                ])
                ->schema([
                    TextInput::make('month')
                        ->label(__('analytics.monthly.fields.month_input'))
                        ->required()
                        ->regex('/^\d{4}-\d{2}$/'),
                ])
                ->action(function (array $data): void {
                    /** @var User|null $actor */
                    $actor = auth()->user();
                    $report = app(AnalyticsService::class)->generateMonthlyReport(
                        month: (string) $data['month'],
                        actor: $actor,
                    );

                    Notification::make()
                        ->title(__('analytics.monthly.notifications.generated', [
                            'month' => $report->report_month,
                            'mau' => $report->mau,
                        ]))
                        ->success()
                        ->send();
                }),
        ];
    }
}
