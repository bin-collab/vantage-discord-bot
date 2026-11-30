<?php

namespace App\Filament\Resources\DiscordChannels\Pages;

use App\Filament\Resources\DiscordChannels\DiscordChannelResource;
use App\Models\User;
use App\Services\Discord\DiscordBotClient;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Throwable;

class ListDiscordChannels extends ListRecords
{
    protected static string $resource = DiscordChannelResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('syncStructure')
                ->label('从 Discord 同步频道与身份组')
                ->icon(Heroicon::OutlinedArrowPath)
                ->visible(function (): bool {
                    $user = auth()->user();

                    return $user instanceof User && ($user->hasPermission('channels.manage') || $user->hasPermission('bot.manage'));
                })
                ->action(function (): void {
                    try {
                        $result = app(DiscordBotClient::class)->triggerSync();
                        $channels = $result['channels_synced'] ?? 0;
                        $roles = $result['roles_synced'] ?? 0;
                        Notification::make()
                            ->title("同步完成（频道 {$channels} 个，身份组 {$roles} 个）")
                            ->success()
                            ->send();
                    } catch (Throwable $exception) {
                        Notification::make()
                            ->title('同步失败')
                            ->body($exception->getMessage())
                            ->danger()
                            ->send();
                    }
                }),
        ];
    }
}
