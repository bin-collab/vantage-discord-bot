<?php

namespace App\Filament\Resources\DiscordChannels\Pages;

use App\Filament\Resources\DiscordChannels\DiscordChannelResource;
use App\Models\DiscordChannel;
use App\Models\User;
use App\Services\Discord\DiscordSyncService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Throwable;

class EditDiscordChannel extends EditRecord
{
    protected static string $resource = DiscordChannelResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }

    protected function afterSave(): void
    {
        /** @var DiscordChannel $record */
        $record = $this->record;

        if (! $record->accessRules()->exists()) {
            return;
        }

        /** @var User|null $actor */
        $actor = auth()->user();

        try {
            app(DiscordSyncService::class)->syncChannelPermissions($record, $actor);
            Notification::make()->title('频道权限规则已推送至 Discord')->success()->send();
        } catch (Throwable $exception) {
            Notification::make()->title('规则已保存，但推送 Discord 失败')->body($exception->getMessage())->warning()->send();
        }
    }
}
