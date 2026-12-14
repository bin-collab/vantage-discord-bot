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
                ->label(__('content.webinar.actions.generate_ai_summary'))
                ->icon(Heroicon::OutlinedSparkles)
                ->visible(fn (): bool => auth()->user()?->can('update', $this->record) ?? false)
                ->action(function (): void {
                    /** @var Webinar $webinar */
                    $webinar = $this->record;
                    try {
                        $draft = app(WebinarService::class)->generateSummaryDraft($webinar);
                        $webinar->update(['summary' => $draft]);
                        Notification::make()->title(__('content.webinar.notifications.summary_generated'))->success()->send();
                    } catch (Throwable $exception) {
                        Notification::make()->title(__('content.webinar.notifications.generate_failed'))->body($exception->getMessage())->danger()->send();
                    }
                }),
            Action::make('publishRecap')
                ->label(__('content.webinar.actions.publish_recap'))
                ->icon(Heroicon::OutlinedPaperAirplane)
                ->color('success')
                ->visible(fn (): bool => auth()->user()?->can('update', $this->record) ?? false)
                ->schema([
                    Toggle::make('pin')
                        ->label(__('content.webinar.fields.pin_recap'))
                        ->default(true),
                ])
                ->action(function (array $data): void {
                    /** @var Webinar $webinar */
                    $webinar = $this->record;
                    /** @var User|null $actor */
                    $actor = auth()->user();
                    try {
                        app(WebinarService::class)->publishRecap($webinar, $actor, (bool) ($data['pin'] ?? true));
                        Notification::make()->title(__('content.webinar.notifications.recap_published'))->success()->send();
                    } catch (Throwable $exception) {
                        Notification::make()->title(__('content.webinar.notifications.publish_failed'))->body($exception->getMessage())->danger()->send();
                    }
                }),
            Action::make('recordAttendance')
                ->label(__('content.webinar.actions.record_attendance'))
                ->icon(Heroicon::OutlinedUserPlus)
                ->visible(fn (): bool => auth()->user()?->can('update', $this->record) ?? false)
                ->schema([
                    TextInput::make('discord_user_id')
                        ->label(__('content.webinar.fields.discord_user_id'))
                        ->required()
                        ->maxLength(32),
                    TextInput::make('duration_minutes')
                        ->label(__('content.webinar.fields.duration_minutes'))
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
                    Notification::make()->title(__('content.webinar.notifications.attendance_recorded'))->success()->send();
                }),
            EditAction::make(),
        ];
    }
}
