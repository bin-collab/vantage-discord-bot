<?php

namespace App\Filament\Resources\DailyAnalytics;

use App\Filament\Resources\DailyAnalytics\Pages\ListDailyAnalytics;
use App\Models\DailyAnalytic;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class DailyAnalyticResource extends Resource
{
    protected static ?string $model = DailyAnalytic::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPresentationChartLine;

    protected static string|UnitEnum|null $navigationGroup = '数据报表';

    protected static ?string $navigationLabel = '每日运营指标';

    protected static ?string $modelLabel = '每日指标';

    protected static ?string $pluralModelLabel = '每日运营指标';

    protected static ?int $navigationSort = 2;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('metric_date', 'desc')
            ->columns([
                TextColumn::make('metric_date')
                    ->label('日期 (UTC)')
                    ->date('Y-m-d')
                    ->sortable(),
                TextColumn::make('dau')
                    ->label('DAU')
                    ->sortable(),
                TextColumn::make('new_members')
                    ->label('新增成员'),
                TextColumn::make('messages_count')
                    ->label('消息量')
                    ->sortable(),
                TextColumn::make('ai_questions_count')
                    ->label('AI 问答'),
                TextColumn::make('ai_escalated_count')
                    ->label('AI 转人工'),
                TextColumn::make('tickets_created_count')
                    ->label('新增工单'),
                TextColumn::make('avg_first_response_minutes')
                    ->label('平均首次回复(分)')
                    ->placeholder('-'),
                TextColumn::make('moderation_events_count')
                    ->label('风控事件'),
            ]);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDailyAnalytics::route('/'),
        ];
    }
}
