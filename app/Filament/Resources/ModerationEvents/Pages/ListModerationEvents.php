<?php

namespace App\Filament\Resources\ModerationEvents\Pages;

use App\Filament\Resources\ModerationEvents\ModerationEventResource;
use App\Models\DiscordChannel;
use App\Models\DiscordServer;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListModerationEvents extends ListRecords
{
    protected static string $resource = ModerationEventResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('configureComplianceChannel')
                ->label('配置合规升级频道')
                ->icon(Heroicon::OutlinedBellAlert)
                ->visible(function (): bool {
                    $user = auth()->user();

                    return $user instanceof User && ($user->hasPermission('moderation.manage') || $user->hasPermission('compliance.manage'));
                })
                ->fillForm(fn (): array => [
                    'compliance_channel_id' => DiscordServer::query()->where('is_active', true)->value('compliance_channel_id'),
                ])
                ->schema([
                    Select::make('compliance_channel_id')
                        ->label('Discord 私密合规通报频道')
                        ->options(fn (): array => DiscordChannel::query()
                            ->where('is_active', true)
                            ->whereIn('channel_type', ['text', 'announcement'])
                            ->pluck('name', 'channel_id')
                            ->all())
                        ->searchable()
                        ->nullable()
                        ->helperText('触发高风险违规或竞品推广时，Bot 将自动在此频道发送合规升级警报。'),
                ])
                ->action(function (array $data): void {
                    $server = DiscordServer::query()->where('is_active', true)->first();
                    if ($server === null) {
                        Notification::make()->title('尚未同步任何 Discord 服务器')->warning()->send();

                        return;
                    }

                    $before = ['compliance_channel_id' => $server->compliance_channel_id];
                    $server->update(['compliance_channel_id' => $data['compliance_channel_id'] ?? null]);

                    app(AuditLogger::class)->record(
                        action: 'moderation.compliance_channel_updated',
                        resourceType: DiscordServer::class,
                        resourceId: (string) $server->getKey(),
                        before: $before,
                        after: ['compliance_channel_id' => $server->compliance_channel_id],
                    );

                    Notification::make()->title('合规升级频道已保存')->success()->send();
                }),
        ];
    }
}
