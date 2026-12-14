<?php

namespace App\Filament\Resources\MonthlyReports;

use App\Enums\AdminNavigationGroup;
use App\Filament\Resources\MonthlyReports\Pages\ListMonthlyReports;
use App\Filament\Resources\MonthlyReports\Pages\ViewMonthlyReport;
use App\Models\MonthlyReport;
use App\Models\User;
use App\Services\Analytics\AnalyticsService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

class MonthlyReportResource extends Resource
{
    protected static ?string $model = MonthlyReport::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBarSquare;

    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::Analytics;

    protected static ?int $navigationSort = 1;

    public static function getNavigationLabel(): string
    {
        return __('analytics.monthly.nav_label');
    }

    public static function getModelLabel(): string
    {
        return __('analytics.monthly.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('analytics.monthly.plural_label');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('analytics.monthly.sections.core_metrics'))
                    ->columns(4)
                    ->schema([
                        TextEntry::make('report_month')
                            ->label(__('analytics.monthly.fields.report_month'))
                            ->badge(),
                        TextEntry::make('mau')
                            ->label(__('analytics.monthly.fields.mau_full')),
                        TextEntry::make('avg_dau')
                            ->label(__('analytics.monthly.fields.avg_dau')),
                        TextEntry::make('new_members')
                            ->label(__('analytics.monthly.fields.new_members')),
                        TextEntry::make('messages_count')
                            ->label(__('analytics.monthly.fields.messages_count')),
                        TextEntry::make('avg_first_response_minutes')
                            ->label(__('analytics.monthly.fields.avg_first_response_full'))
                            ->placeholder('-'),
                        TextEntry::make('avg_resolution_minutes')
                            ->label(__('analytics.monthly.fields.avg_resolution_minutes'))
                            ->placeholder('-'),
                        TextEntry::make('moderation_events_count')
                            ->label(__('analytics.monthly.fields.moderation_events_count')),
                    ]),
                Section::make(__('analytics.monthly.sections.ai_webinar'))
                    ->columns(3)
                    ->schema([
                        TextEntry::make('ai_questions_count')
                            ->label(__('analytics.monthly.fields.ai_questions_full')),
                        TextEntry::make('ai_escalation_rate')
                            ->label(__('analytics.monthly.fields.ai_escalation_rate'))
                            ->formatStateUsing(fn (?float $state): string => $state !== null ? "{$state}%" : '-'),
                        TextEntry::make('webinars_count')
                            ->label(__('analytics.monthly.fields.webinars_count')),
                        TextEntry::make('webinar_registrations_count')
                            ->label(__('analytics.monthly.fields.webinar_registrations_count')),
                        TextEntry::make('webinar_attendances_count')
                            ->label(__('analytics.monthly.fields.webinar_attendances_count')),
                        TextEntry::make('webinar_attendance_rate')
                            ->label(__('analytics.monthly.fields.webinar_attendance_rate'))
                            ->formatStateUsing(fn (?float $state): string => $state !== null ? "{$state}%" : '-'),
                    ]),
                Section::make(__('analytics.monthly.sections.breakdown'))
                    ->columns(3)
                    ->schema([
                        TextEntry::make('top_faqs_json')
                            ->label(__('analytics.monthly.fields.top_faqs'))
                            ->formatStateUsing(fn (mixed $state): string => $state ? json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) : '-')
                            ->prose(),
                        TextEntry::make('unresolved_questions_json')
                            ->label(__('analytics.monthly.fields.unresolved_questions'))
                            ->formatStateUsing(fn (mixed $state): string => $state ? json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) : '-')
                            ->prose(),
                        TextEntry::make('channel_breakdown_json')
                            ->label(__('analytics.monthly.fields.channel_breakdown'))
                            ->formatStateUsing(fn (mixed $state): string => $state ? json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) : '-')
                            ->prose(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('report_month', 'desc')
            ->columns([
                TextColumn::make('report_month')
                    ->label(__('analytics.monthly.fields.month_short'))
                    ->badge()
                    ->sortable(),
                TextColumn::make('mau')
                    ->label(__('analytics.monthly.fields.mau'))
                    ->sortable(),
                TextColumn::make('messages_count')
                    ->label(__('analytics.monthly.fields.messages_count'))
                    ->sortable(),
                TextColumn::make('avg_first_response_minutes')
                    ->label(__('analytics.monthly.fields.avg_first_response_short'))
                    ->placeholder('-'),
                TextColumn::make('ai_questions_count')
                    ->label(__('analytics.monthly.fields.ai_questions_short')),
                TextColumn::make('webinar_attendance_rate')
                    ->label(__('analytics.monthly.fields.webinar_attendance_rate_full'))
                    ->formatStateUsing(fn (?float $state): string => $state !== null ? "{$state}%" : '-'),
                TextColumn::make('generated_at')
                    ->label(__('analytics.monthly.fields.generated_at'))
                    ->dateTime('Y-m-d H:i')
                    ->sortable(),
            ])
            ->recordActions([
                ViewAction::make(),
                Action::make('exportCsv')
                    ->label(__('analytics.monthly.actions.export_csv'))
                    ->icon(Heroicon::OutlinedArrowDownTray)
                    ->visible(function (): bool {
                        $user = auth()->user();

                        return $user instanceof User && $user->hasPermission('analytics.export');
                    })
                    ->action(function (MonthlyReport $record): StreamedResponse {
                        /** @var User|null $actor */
                        $actor = auth()->user();
                        $csv = app(AnalyticsService::class)->buildCsvExport($record, $actor);

                        return response()->streamDownload(
                            static function () use ($csv): void {
                                echo $csv;
                            },
                            "pcms-monthly-report-{$record->report_month}.csv",
                            ['Content-Type' => 'text/csv; charset=UTF-8'],
                        );
                    }),
            ]);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMonthlyReports::route('/'),
            'view' => ViewMonthlyReport::route('/{record}'),
        ];
    }
}
