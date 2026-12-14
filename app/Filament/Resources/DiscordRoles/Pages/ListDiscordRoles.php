<?php

namespace App\Filament\Resources\DiscordRoles\Pages;

use App\Filament\Resources\DiscordRoles\DiscordRoleResource;
use App\Models\DiscordRole;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Discord\DiscordBotClient;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Throwable;

class ListDiscordRoles extends ListRecords
{
    protected static string $resource = DiscordRoleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
            Action::make('syncNow')
                ->label(__('community.role.actions.sync_now'))
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('warning')
                ->action(function (): void {
                    try {
                        $result = app(DiscordBotClient::class)->triggerSync(includeMembers: false);
                        Notification::make()
                            ->title(__('community.role.notifications.sync_done'))
                            ->body(__('community.role.notifications.sync_body', ['count' => $result['roles_synced'] ?? 0]))
                            ->success()
                            ->send();
                    } catch (Throwable $exception) {
                        Notification::make()
                            ->title(__('community.role.notifications.sync_failed'))
                            ->body($exception->getMessage())
                            ->danger()
                            ->send();
                    }
                }),
            Action::make('pruneInactive')
                ->label(__('community.role.actions.prune_inactive'))
                ->icon(Heroicon::OutlinedTrash)
                ->color('danger')
                ->requiresConfirmation()
                ->modalHeading(__('community.role.actions.prune_heading'))
                ->modalDescription(__('community.role.actions.prune_description'))
                ->visible(fn (): bool => DiscordRole::query()->where('is_active', false)->exists())
                ->action(function (): void {
                    $deleted = DiscordRole::query()->where('is_active', false)->delete();
                    /** @var User|null $actor */
                    $actor = auth()->user();

                    app(AuditLogger::class)->record(
                        action: 'discord.roles_pruned_inactive',
                        resourceType: DiscordRole::class,
                        after: ['deleted_count' => $deleted],
                        actor: $actor,
                    );

                    Notification::make()
                        ->title(__('community.role.notifications.pruned', ['count' => $deleted]))
                        ->success()
                        ->send();
                }),
        ];
    }
}
