<?php

namespace App\Filament\Resources\DiscordChannels\Pages;

use App\Filament\Resources\DiscordChannels\DiscordChannelResource;
use App\Models\User;
use App\Services\Discord\DiscordSyncService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateDiscordChannel extends CreateRecord
{
    protected static string $resource = DiscordChannelResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        /** @var User|null $actor */
        $actor = auth()->user();

        return app(DiscordSyncService::class)->createDiscordChannel($data, $actor);
    }
}
