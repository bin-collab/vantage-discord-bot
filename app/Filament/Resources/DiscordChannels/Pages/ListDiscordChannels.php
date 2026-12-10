<?php

namespace App\Filament\Resources\DiscordChannels\Pages;

use App\Filament\Resources\DiscordChannels\DiscordChannelResource;
use App\Models\DiscordChannel;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Discord\DiscordBotClient;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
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
            CreateAction::make()
                ->label('新建 Discord 频道'),
            Action::make('pruneInactive')
                ->label('清理已失效频道')
                ->icon(Heroicon::OutlinedTrash)
                ->color('gray')
                ->requiresConfirmation()
                ->modalHeading('清理本地已失效的频道记录')
                ->modalDescription('将移除所有标记为「存在: ✕」（已在 Discord 删除）的本地镜像记录，不影响现存 Discord 频道。')
                ->visible(function (): bool {
                    $user = auth()->user();

                    return $user instanceof User
                        && $user->hasPermission('channels.manage')
                        && DiscordChannel::query()->where('is_active', false)->exists();
                })
                ->action(function (): void {
                    $count = DiscordChannel::query()->where('is_active', false)->delete();

                    app(AuditLogger::class)->record(
                        action: 'channel.pruned_inactive',
                        resourceType: DiscordChannel::class,
                        after: ['removed_count' => $count],
                    );

                    Notification::make()
                        ->title("已清理 {$count} 条已失效频道记录")
                        ->success()
                        ->send();
                }),
            Action::make('syncStructure')
                ->label('从 Discord 同步频道与身份组')
                ->icon(Heroicon::OutlinedArrowPath)
                ->visible(function (): bool {
                    $user = auth()->user();

                    return $user instanceof User && ($user->hasPermission('channels.manage') || $user->hasPermission('bot.manage'));
                })
                ->action(function (): void {
                    try {
                        $result = app(DiscordBotClient::class)->triggerSync(includeMembers: false);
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
