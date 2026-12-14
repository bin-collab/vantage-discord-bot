<?php

namespace App\Filament\Resources\PartnerLevels\Pages;

use App\Filament\Resources\PartnerLevels\PartnerLevelResource;
use App\Models\DiscordServer;
use App\Models\PartnerLevel;
use App\Models\User;
use App\Services\Discord\DiscordSyncService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Throwable;

class ListPartnerLevels extends ListRecords
{
    protected static string $resource = PartnerLevelResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('provisionTierRoles')
                ->label(__('members.level.actions.provision_tier_roles'))
                ->icon(Heroicon::OutlinedSparkles)
                ->color('warning')
                ->requiresConfirmation()
                ->modalHeading(__('members.level.actions.provision_tier_roles'))
                ->modalDescription(__('members.level.actions.provision_description'))
                ->action(function (): void {
                    $server = DiscordServer::query()->where('is_active', true)->first();
                    if ($server === null) {
                        Notification::make()
                            ->title(__('members.level.notifications.no_active_server'))
                            ->danger()
                            ->send();

                        return;
                    }

                    $levels = PartnerLevel::query()->where('is_active', true)->orderBy('sort_order')->get();
                    /** @var User|null $actor */
                    $actor = auth()->user();

                    try {
                        $summary = app(DiscordSyncService::class)->ensureLevelRoleMappingsForServer($server, $levels, $actor);

                        Notification::make()
                            ->title(__('members.level.notifications.provision_done'))
                            ->body(__('members.level.notifications.provision_body', [
                                'roles' => $summary['roles_provisioned'],
                                'members' => $summary['members_synced'],
                            ]))
                            ->success()
                            ->send();
                    } catch (Throwable $exception) {
                        Notification::make()
                            ->title(__('members.level.notifications.provision_failed'))
                            ->body($exception->getMessage())
                            ->danger()
                            ->send();
                    }
                }),
            CreateAction::make(),
        ];
    }
}
