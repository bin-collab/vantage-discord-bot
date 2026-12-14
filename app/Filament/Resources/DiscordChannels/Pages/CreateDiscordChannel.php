<?php

namespace App\Filament\Resources\DiscordChannels\Pages;

use App\Filament\Resources\DiscordChannels\DiscordChannelResource;
use App\Models\DiscordChannel;
use App\Models\User;
use App\Services\Discord\DiscordSyncService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Throwable;

class CreateDiscordChannel extends CreateRecord
{
    protected static string $resource = DiscordChannelResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        /** @var User|null $actor */
        $actor = auth()->user();

        try {
            return app(DiscordSyncService::class)->createDiscordChannel($data, $actor);
        } catch (Throwable $exception) {
            Notification::make()
                ->title(__('community.channel.notifications.create_failed'))
                ->body($exception->getMessage())
                ->danger()
                ->send();

            $this->halt();

            return new DiscordChannel;
        }
    }
}
