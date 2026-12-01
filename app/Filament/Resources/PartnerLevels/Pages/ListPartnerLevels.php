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
                ->label('一键初始化等级身份组')
                ->icon(Heroicon::OutlinedSparkles)
                ->color('warning')
                ->requiresConfirmation()
                ->modalHeading('一键初始化等级身份组')
                ->modalDescription('将为当前活跃服务器自动创建缺失的等级 Discord 身份组、绑定映射，并同步所有已激活合作伙伴的身份组。')
                ->action(function (): void {
                    $server = DiscordServer::query()->where('is_active', true)->first();
                    if ($server === null) {
                        Notification::make()
                            ->title('未找到活跃的 Discord 服务器')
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
                            ->title('等级身份组初始化完成')
                            ->body("新增身份组与映射 {$summary['roles_provisioned']} 个，已同步合作伙伴 {$summary['members_synced']} 人。")
                            ->success()
                            ->send();
                    } catch (Throwable $exception) {
                        Notification::make()
                            ->title('初始化等级身份组失败')
                            ->body($exception->getMessage())
                            ->danger()
                            ->send();
                    }
                }),
            CreateAction::make(),
        ];
    }
}
