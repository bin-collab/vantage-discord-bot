<?php

namespace App\Filament\Resources\Partners\Pages;

use App\Filament\Resources\Partners\PartnerResource;
use App\Models\User;
use App\Services\Discord\DiscordBotClient;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Throwable;

class ListPartners extends ListRecords
{
    protected static string $resource = PartnerResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('syncFromDiscord')
                ->label('从 Discord 同步成员')
                ->icon(Heroicon::OutlinedArrowPath)
                ->visible(function (): bool {
                    $user = auth()->user();

                    return $user instanceof User && ($user->hasPermission('partners.manage') || $user->hasPermission('bot.manage'));
                })
                ->action(function (): void {
                    try {
                        $result = app(DiscordBotClient::class)->triggerSync();
                        $count = $result['members_synced'] ?? 0;
                        Notification::make()
                            ->title("同步完成（已同步 {$count} 名成员）")
                            ->success()
                            ->send();
                    } catch (Throwable $exception) {
                        Notification::make()
                            ->title('触发同步失败')
                            ->body($exception->getMessage())
                            ->danger()
                            ->send();
                    }
                }),
        ];
    }
}
