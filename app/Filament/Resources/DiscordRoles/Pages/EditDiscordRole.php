<?php

namespace App\Filament\Resources\DiscordRoles\Pages;

use App\Filament\Resources\DiscordRoles\DiscordRoleResource;
use App\Models\DiscordRole;
use App\Models\User;
use App\Services\Discord\DiscordSyncService;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Throwable;

class EditDiscordRole extends EditRecord
{
    protected static string $resource = DiscordRoleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DiscordRoleResource::configureDeleteAction(DeleteAction::make()),
        ];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var DiscordRole $role */
        $role = $record;
        /** @var User|null $actor */
        $actor = auth()->user();

        try {
            return app(DiscordSyncService::class)->updateDiscordRole($role, $data, $actor);
        } catch (Throwable $exception) {
            Notification::make()
                ->title(__('community.role.notifications.update_failed'))
                ->body($exception->getMessage())
                ->danger()
                ->send();

            $this->halt();

            return $role;
        }
    }
}
