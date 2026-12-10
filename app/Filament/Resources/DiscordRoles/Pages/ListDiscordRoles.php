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
                ->label('立即同步')
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('warning')
                ->action(function (): void {
                    try {
                        $result = app(DiscordBotClient::class)->triggerSync(includeMembers: false);
                        Notification::make()
                            ->title('Discord 身份组同步完成')
                            ->body('已同步身份组 '.($result['roles_synced'] ?? 0).' 个。')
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
            Action::make('pruneInactive')
                ->label('清理已失效身份组')
                ->icon(Heroicon::OutlinedTrash)
                ->color('danger')
                ->requiresConfirmation()
                ->modalHeading('清理已失效的 Discord 身份组')
                ->modalDescription('将移除所有「存在 = 否」（已在 Discord 删除）的本地镜像记录，不影响 Discord 服务器现有身份组。')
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
                        ->title("已清理 {$deleted} 条已失效的身份组记录")
                        ->success()
                        ->send();
                }),
        ];
    }
}
