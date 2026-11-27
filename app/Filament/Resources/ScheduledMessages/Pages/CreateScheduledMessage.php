<?php

namespace App\Filament\Resources\ScheduledMessages\Pages;

use App\Filament\Resources\ScheduledMessages\ScheduledMessageResource;
use App\Models\DiscordServer;
use Filament\Resources\Pages\CreateRecord;

class CreateScheduledMessage extends CreateRecord
{
    protected static string $resource = ScheduledMessageResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['created_by'] = auth()->id();
        $data['server_id'] ??= DiscordServer::query()->where('is_active', true)->value('id');

        return $data;
    }
}
