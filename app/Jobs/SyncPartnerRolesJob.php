<?php

namespace App\Jobs;

use App\Models\Partner;
use App\Models\User;
use App\Services\Discord\DiscordSyncService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SyncPartnerRolesJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [10, 30, 60];

    public function __construct(
        public int $partnerId,
        public ?int $actorUserId = null,
    ) {}

    public function handle(DiscordSyncService $syncService): void
    {
        $partner = Partner::query()->find($this->partnerId);
        if ($partner === null) {
            return;
        }

        $actor = $this->actorUserId !== null ? User::query()->find($this->actorUserId) : null;

        $syncService->syncPartnerRoles($partner, $actor);
    }
}
