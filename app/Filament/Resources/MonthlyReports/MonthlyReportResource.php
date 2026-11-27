<?php

namespace App\Filament\Resources\MonthlyReports;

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

    protected static string|UnitEnum|null $navigationGroup = '数据报表';

    protected static ?string $navigationLabel = '月度运营报告';

    protected static ?string $modelLabel = '月度报告';

    protected static ?string $pluralModelLabel = '月度运营报告';

    protected static ?int $navigationSort = 1;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('核心月度运营指标')
                    ->columns(4)
                    ->schema([
                        TextEntry::make('report_month')
                            ->label('报告月份')
                            ->badge(),
                        TextEntry::make('mau')
                            ->label('月活跃成员 (MAU)'),
                        TextEntry::make('avg_dau')
                            ->label('日均活跃 (Avg DAU)'),
                        TextEntry::make('new_members')
                            ->label('新增成员数'),
                        TextEntry::make('messages_count')
                            ->label('消息总量'),
                        TextEntry::make('avg_first_response_minutes')
                            ->label('平均首次回复 (分钟)')
                            ->placeholder('-'),
                        TextEntry::make('avg_resolution_minutes')
                            ->label('平均解决时长 (分钟)')
                            ->placeholder('-'),
                        TextEntry::make('moderation_events_count')
                            ->label('风控拦截事件'),
                    ]),
                Section::make('AI 支援与 Webinar 成效')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('ai_questions_count')
                            ->label('AI FAQ 问答量'),
                        TextEntry::make('ai_escalation_rate')
                            ->label('AI 转人工率')
                            ->formatStateUsing(fn (?float $state): string => $state !== null ? "{$state}%" : '-'),
                        TextEntry::make('webinars_count')
                            ->label('Webinar 场次'),
                        TextEntry::make('webinar_registrations_count')
                            ->label('报名人次'),
                        TextEntry::make('webinar_attendances_count')
                            ->label('实际出席人次'),
                        TextEntry::make('webinar_attendance_rate')
                            ->label('出席率')
                            ->formatStateUsing(fn (?float $state): string => $state !== null ? "{$state}%" : '-'),
                    ]),
                Section::make('热门 FAQ 与频道分布')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('top_faqs_json')
                            ->label('Top 命中 FAQ')
                            ->formatStateUsing(fn (mixed $state): string => $state ? json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) : '-')
                            ->prose(),
                        TextEntry::make('unresolved_questions_json')
                            ->label('未命中待补充问题')
                            ->formatStateUsing(fn (mixed $state): string => $state ? json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) : '-')
                            ->prose(),
                        TextEntry::make('channel_breakdown_json')
                            ->label('频道消息分布')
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
                    ->label('月份')
                    ->badge()
                    ->sortable(),
                TextColumn::make('mau')
                    ->label('MAU')
                    ->sortable(),
                TextColumn::make('messages_count')
                    ->label('消息总量')
                    ->sortable(),
                TextColumn::make('avg_first_response_minutes')
                    ->label('平均首次回复(分)')
                    ->placeholder('-'),
                TextColumn::make('ai_questions_count')
                    ->label('AI 问答量'),
                TextColumn::make('webinar_attendance_rate')
                    ->label('Webinar 出席率')
                    ->formatStateUsing(fn (?float $state): string => $state !== null ? "{$state}%" : '-'),
                TextColumn::make('generated_at')
                    ->label('生成时间 (UTC)')
                    ->dateTime('Y-m-d H:i')
                    ->sortable(),
            ])
            ->recordActions([
                ViewAction::make(),
                Action::make('exportCsv')
                    ->label('导出 CSV')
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
