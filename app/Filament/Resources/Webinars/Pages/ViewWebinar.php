<?php

namespace App\Filament\Resources\Webinars\Pages;

use App\Filament\Resources\Webinars\WebinarResource;
use App\Models\User;
use App\Models\Webinar;
use App\Services\Content\WebinarService;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Throwable;

class ViewWebinar extends ViewRecord
{
    protected static string $resource = WebinarResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('generateAiSummary')
                ->label('AI 生成重点回顾')
                ->icon(Heroicon::OutlinedSparkles)
                ->visible(fn (): bool => auth()->user()?->can('update', $this->record) ?? false)
                ->action(function (): void {
                    /** @var Webinar $webinar */
                    $webinar = $this->record;
                    try {
                        $draft = app(WebinarService::class)->generateSummaryDraft($webinar);
                        $webinar->update(['summary' => $draft]);
                        Notification::make()->title('已生成重点回顾草稿')->success()->send();
                    } catch (Throwable $exception) {
                        Notification::make()->title('生成失败')->body($exception->getMessage())->danger()->send();
                    }
                }),
            Action::make('publishRecap')
                ->label('发布录影与回顾')
                ->icon(Heroicon::OutlinedPaperAirplane)
                ->color('success')
                ->visible(fn (): bool => auth()->user()?->can('update', $this->record) ?? false)
                ->schema([
                    Toggle::make('pin')
                        ->label('置顶回顾消息')
                        ->default(true),
                ])
                ->action(function (array $data): void {
                    /** @var Webinar $webinar */
                    $webinar = $this->record;
                    /** @var User|null $actor */
                    $actor = auth()->user();
                    try {
                        app(WebinarService::class)->publishRecap($webinar, $actor, (bool) ($data['pin'] ?? true));
                        Notification::make()->title('已发布研讨会录影与重点回顾至 Discord')->success()->send();
                    } catch (Throwable $exception) {
                        Notification::make()->title('发布失败')->body($exception->getMessage())->danger()->send();
                    }
                }),
            Action::make('recordAttendance')
                ->label('登记出席')
                ->icon(Heroicon::OutlinedUserPlus)
                ->visible(fn (): bool => auth()->user()?->can('update', $this->record) ?? false)
                ->schema([
                    TextInput::make('discord_user_id')
                        ->label('Discord User ID')
                        ->required()
                        ->maxLength(32),
                    TextInput::make('duration_minutes')
                        ->label('参会时长 (分钟)')
                        ->numeric(),
                ])
                ->action(function (array $data): void {
                    /** @var Webinar $webinar */
                    $webinar = $this->record;
                    app(WebinarService::class)->recordAttendance(
                        webinar: $webinar,
                        discordUserId: (string) $data['discord_user_id'],
                        source: 'manual_import',
                        durationMinutes: isset($data['duration_minutes']) ? (int) $data['duration_minutes'] : null,
                    );
                    Notification::make()->title('已登记出席记录')->success()->send();
                }),
            EditAction::make(),
        ];
    }
}
