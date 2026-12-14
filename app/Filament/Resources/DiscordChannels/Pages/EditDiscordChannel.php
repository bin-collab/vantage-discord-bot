<?php

namespace App\Filament\Resources\DiscordChannels\Pages;

use App\Filament\Resources\DiscordChannels\DiscordChannelResource;
use App\Models\DiscordChannel;
use App\Models\User;
use App\Services\Discord\DiscordSyncService;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Throwable;

class EditDiscordChannel extends EditRecord
{
    protected static string $resource = DiscordChannelResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DiscordChannelResource::configureDeleteAction(DeleteAction::make()),
        ];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var DiscordChannel $channel */
        $channel = $record;
        /** @var User|null $actor */
        $actor = auth()->user();

        try {
            return app(DiscordSyncService::class)->updateDiscordChannel($channel, $data, $actor);
        } catch (Throwable $exception) {
            Notification::make()
                ->title(__('community.channel.notifications.update_failed'))
                ->body($exception->getMessage())
                ->danger()
                ->send();

            $this->halt();

            return $channel;
        }
    }

    protected function afterSave(): void
    {
        /** @var DiscordChannel $record */
        $record = $this->record;

        if (! $record->accessRules()->exists()) {
            Notification::make()->title(__('community.channel.notifications.updated_synced'))->success()->send();

            return;
        }

        /** @var User|null $actor */
        $actor = auth()->user();

        try {
            app(DiscordSyncService::class)->syncChannelPermissions($record, $actor);
            Notification::make()->title(__('community.channel.notifications.updated_with_permissions'))->success()->send();
        } catch (Throwable $exception) {
            Notification::make()->title(__('community.channel.notifications.saved_permissions_failed'))->body($exception->getMessage())->warning()->send();
        }
    }
}
