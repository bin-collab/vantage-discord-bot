<?php

namespace App\Filament\Widgets;

use App\Enums\StaffRole;
use App\Filament\Resources\AuditLogs\AuditLogResource;
use App\Models\AuditLog;
use App\Models\User;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

class BotHealthWidget extends StatsOverviewWidget
{
    protected ?string $pollingInterval = '30s';

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->hasPermission('dashboard.view');
    }

    protected function getStats(): array
    {
        $heartbeat = Cache::get('discord_bot:heartbeat');
        $timeout = (int) config('discord.bot.heartbeat_timeout_seconds', 90);

        $isOnline = false;
        $description = '尚未收到 Bot 心跳';
        $latencyLabel = '-';

        if (is_array($heartbeat) && isset($heartbeat['received_at'])) {
            $receivedAt = Carbon::parse($heartbeat['received_at']);
            $ageSeconds = $receivedAt->diffInSeconds(now()->utc());
            $isOnline = $ageSeconds <= $timeout && ($heartbeat['status'] ?? '') === 'online';
            $latency = $heartbeat['latency_ms'] ?? null;
            $latencyLabel = is_numeric($latency) ? "{$latency} ms" : '-';
            $botTag = $heartbeat['bot_tag'] ?? 'Discord Bot';
            $description = "{$botTag} · 延迟 {$latencyLabel} · {$ageSeconds}s 前上报";
        }

        $failedAuditCount = AuditLog::query()
            ->where('result', 'failure')
            ->where('created_at', '>=', now()->utc()->subDay())
            ->count();

        $currentUser = auth()->user();
        $isOwner = $currentUser instanceof User && $currentUser->isOwner();

        $staffBaseQuery = User::query()
            ->where('is_active', true)
            ->when(
                ! $isOwner,
                fn ($q) => $q->whereDoesntHave('roles', fn ($r) => $r->where('slug', StaffRole::Owner->value)),
            );

        $activeStaffCount = (clone $staffBaseQuery)->count();
        $discordBoundCount = (clone $staffBaseQuery)
            ->whereNotNull('discord_user_id')
            ->count();

        return [
            Stat::make('Discord Bot 状态', $isOnline ? '在线 (Online)' : '离线 (Offline)')
                ->description($description)
                ->color($isOnline ? 'success' : 'danger'),
            Stat::make('活跃后台员工数', (string) $activeStaffCount)
                ->description("其中 {$discordBoundCount} 名已绑定 Discord ID")
                ->color('primary'),
            Stat::make('近 24 小时异常审计', (string) $failedAuditCount)
                ->description('登录失败、未授权接口或 Bot 错误告警')
                ->color($failedAuditCount > 0 ? 'danger' : 'success')
                ->url(
                    auth()->user()?->can('viewAny', AuditLog::class)
                        ? AuditLogResource::getUrl('index', ['tableFilters' => ['result' => ['value' => 'failure']]])
                        : null,
                ),
        ];
    }
}
