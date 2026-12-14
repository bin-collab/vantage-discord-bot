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
                ->label(__('community.channel.actions.create')),
            Action::make('pruneInactive')
                ->label(__('community.channel.actions.prune_inactive'))
                ->icon(Heroicon::OutlinedTrash)
                ->color('gray')
                ->requiresConfirmation()
                ->modalHeading(__('community.channel.actions.prune_heading'))
                ->modalDescription(__('community.channel.actions.prune_description'))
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
                        ->title(__('community.channel.notifications.pruned', ['count' => $count]))
                        ->success()
                        ->send();
                }),
            Action::make('syncStructure')
                ->label(__('community.channel.actions.sync_structure'))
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
                            ->title(__('community.channel.notifications.sync_done', ['channels' => $channels, 'roles' => $roles]))
                            ->success()
                            ->send();
                    } catch (Throwable $exception) {
                        Notification::make()
                            ->title(__('community.channel.notifications.sync_failed'))
                            ->body($exception->getMessage())
                            ->danger()
                            ->send();
                    }
                }),
        ];
    }
}
