<?php

namespace App\Services\Audit;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;

class AuditLogger
{
    /**
     * Record an immutable audit log entry.
     *
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    public function record(
        string $action,
        ?string $resourceType = null,
        ?string $resourceId = null,
        ?array $before = null,
        ?array $after = null,
        string $result = 'success',
        ?User $actor = null,
        string $actorType = 'user',
        ?string $actorId = null,
        ?string $actorName = null,
        ?Request $request = null,
    ): AuditLog {
        $resolvedRequest = $request ?? (app()->bound('request') ? request() : null);

        if ($actor === null && $actorType === 'user' && auth()->check() && auth()->user() instanceof User) {
            $actor = auth()->user();
        }

        return AuditLog::create([
            'actor_type' => $actor !== null ? 'user' : $actorType,
            'actor_id' => $actor !== null ? (string) $actor->getKey() : $actorId,
            'actor_name' => $actor !== null ? $actor->email : $actorName,
            'action' => $action,
            'resource_type' => $resourceType,
            'resource_id' => $resourceId,
            'before_json' => $before,
            'after_json' => $after,
            'ip_address' => $resolvedRequest?->ip(),
            'user_agent' => $resolvedRequest?->userAgent(),
            'result' => $result,
            'created_at' => now()->utc(),
        ]);
    }
}
