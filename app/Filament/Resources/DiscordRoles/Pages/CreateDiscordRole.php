<?php

namespace App\Filament\Resources\DiscordRoles\Pages;

use App\Filament\Resources\DiscordRoles\DiscordRoleResource;
use App\Models\DiscordRole;
use App\Models\User;
use App\Services\Discord\DiscordSyncService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Throwable;

class CreateDiscordRole extends CreateRecord
{
    protected static string $resource = DiscordRoleResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        /** @var User|null $actor */
        $actor = auth()->user();

        try {
            return app(DiscordSyncService::class)->createDiscordRole($data, $actor);
        } catch (Throwable $exception) {
            Notification::make()
                ->title(__('community.role.notifications.create_failed'))
                ->body($exception->getMessage())
                ->danger()
                ->send();

            $this->halt();

            return new DiscordRole;
        }
    }
}
