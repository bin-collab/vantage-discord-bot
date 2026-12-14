<?php

namespace App\Filament\Resources\DailyAnalytics;

use App\Enums\AdminNavigationGroup;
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

    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::Analytics;

    protected static ?int $navigationSort = 2;

    public static function getNavigationLabel(): string
    {
        return __('analytics.daily.nav_label');
    }

    public static function getModelLabel(): string
    {
        return __('analytics.daily.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('analytics.daily.plural_label');
    }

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
                    ->label(__('analytics.daily.fields.metric_date'))
                    ->date('Y-m-d')
                    ->sortable(),
                TextColumn::make('dau')
                    ->label(__('analytics.daily.fields.dau'))
                    ->sortable(),
                TextColumn::make('new_members')
                    ->label(__('analytics.daily.fields.new_members')),
                TextColumn::make('messages_count')
                    ->label(__('analytics.daily.fields.messages_count'))
                    ->sortable(),
                TextColumn::make('ai_questions_count')
                    ->label(__('analytics.daily.fields.ai_questions_count')),
                TextColumn::make('ai_escalated_count')
                    ->label(__('analytics.daily.fields.ai_escalated_count')),
                TextColumn::make('tickets_created_count')
                    ->label(__('analytics.daily.fields.tickets_created_count')),
                TextColumn::make('avg_first_response_minutes')
                    ->label(__('analytics.daily.fields.avg_first_response_minutes'))
                    ->placeholder('-'),
                TextColumn::make('moderation_events_count')
                    ->label(__('analytics.daily.fields.moderation_events_count')),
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
