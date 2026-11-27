<?php

namespace App\Jobs;

use App\Models\DiscordChannel;
use App\Models\User;
use App\Services\Discord\DiscordSyncService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SyncChannelPermissionsJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [10, 30, 60];

    public function __construct(
        public int $channelId,
        public ?int $actorUserId = null,
    ) {}

    public function handle(DiscordSyncService $syncService): void
    {
        $channel = DiscordChannel::query()->find($this->channelId);
        if ($channel === null) {
            return;
        }

        $actor = $this->actorUserId !== null ? User::query()->find($this->actorUserId) : null;

        $syncService->syncChannelPermissions($channel, $actor);
    }
}
