<?php

namespace App\Filament\Resources\DiscordChannels\Pages;

use App\Filament\Resources\DiscordChannels\DiscordChannelResource;
use App\Models\DiscordChannel;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Discord\DiscordBotClient;
use App\Services\Discord\DiscordSyncService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\TextInput;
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
            Action::make('switchServer')
                ->label(__('community.channel.actions.switch_server'))
                ->icon(Heroicon::OutlinedArrowsRightLeft)
                ->color('danger')
                ->requiresConfirmation()
                ->modalHeading(__('community.channel.actions.switch_server_heading'))
                ->modalDescription(__('community.channel.actions.switch_server_description'))
                ->visible(function (): bool {
                    $user = auth()->user();

                    return $user instanceof User && $user->hasPermission('bot.manage');
                })
                ->fillForm(fn (): array => [
                    'guild_id' => (string) config('discord.guild_id'),
                ])
                ->schema([
                    TextInput::make('guild_id')
                        ->label(__('community.channel.actions.switch_server_guild_id'))
                        ->helperText(__('community.channel.actions.switch_server_guild_id_help'))
                        ->required()
                        ->maxLength(32),
                ])
                ->action(function (array $data): void {
                    /** @var User|null $actor */
                    $actor = auth()->user();

                    try {
                        $result = app(DiscordSyncService::class)->switchServer((string) $data['guild_id'], $actor);

                        Notification::make()
                            ->title(__('community.channel.notifications.switch_done', ['name' => $result['guild_name']]))
                            ->body(__('community.channel.notifications.switch_body', [
                                'removed' => $result['removed_servers'],
                                'channels' => $result['channels_synced'],
                                'roles' => $result['roles_synced'],
                                'members' => $result['members_synced'],
                            ]))
                            ->success()
                            ->send();
                    } catch (Throwable $exception) {
                        Notification::make()
                            ->title(__('community.channel.notifications.switch_failed'))
                            ->body($exception->getMessage())
                            ->danger()
                            ->send();
                    }
                }),
        ];
    }
}
