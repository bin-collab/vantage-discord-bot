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
                ->title('更新 Discord 频道失败')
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
            Notification::make()->title('频道信息已同步更新至 Discord')->success()->send();

            return;
        }

        /** @var User|null $actor */
        $actor = auth()->user();

        try {
            app(DiscordSyncService::class)->syncChannelPermissions($record, $actor);
            Notification::make()->title('频道信息与权限规则已同步至 Discord')->success()->send();
        } catch (Throwable $exception) {
            Notification::make()->title('频道已保存，但权限规则推送 Discord 失败')->body($exception->getMessage())->warning()->send();
        }
    }
}
