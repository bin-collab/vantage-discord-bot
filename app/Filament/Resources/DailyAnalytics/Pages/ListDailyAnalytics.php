<?php

namespace App\Filament\Resources\DailyAnalytics\Pages;

use App\Filament\Resources\DailyAnalytics\DailyAnalyticResource;
use App\Models\User;
use App\Services\Analytics\AnalyticsService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListDailyAnalytics extends ListRecords
{
    protected static string $resource = DailyAnalyticResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('aggregateToday')
                ->label('刷新今日指标')
                ->icon(Heroicon::OutlinedArrowPath)
                ->visible(function (): bool {
                    $user = auth()->user();

                    return $user instanceof User && $user->hasPermission('analytics.view');
                })
                ->action(function (): void {
                    $metric = app(AnalyticsService::class)->aggregateDay(now()->utc());
                    Notification::make()
                        ->title("已更新 {$metric->metric_date->toDateString()} 指标（DAU: {$metric->dau}）")
                        ->success()
                        ->send();
                }),
        ];
    }
}
