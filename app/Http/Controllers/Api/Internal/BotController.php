<?php

namespace App\Http\Controllers\Api\Internal;

use App\Http\Controllers\Controller;
use App\Models\BotEvent;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class BotController extends Controller
{
    public function __construct(public AuditLogger $auditLogger) {}

    public function health(): JsonResponse
    {
        try {
            DB::connection()->getPdo();
            $dbOk = true;
        } catch (\Throwable) {
            $dbOk = false;
        }

        return response()->json([
            'status' => $dbOk ? 'ok' : 'degraded',
            'database' => $dbOk ? 'connected' : 'error',
            'timestamp' => now()->utc()->toIso8601String(),
            'last_heartbeat' => Cache::get('discord_bot:heartbeat'),
        ]);
    }

    public function config(): JsonResponse
    {
        return response()->json([
            'guild_id' => config('discord.guild_id'),
            'heartbeat_interval_seconds' => 30,
            'features' => [
                'moderation_enabled' => true,
                'ai_faq_enabled' => true,
                'member_sync_enabled' => true,
            ],
        ]);
    }

    public function heartbeat(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'guild_id' => ['nullable', 'string', 'max:32'],
            'status' => ['required', 'string', 'max:32'],
            'latency_ms' => ['nullable', 'integer', 'min:0', 'max:60000'],
            'guild_count' => ['nullable', 'integer', 'min:0'],
            'uptime_seconds' => ['nullable', 'integer', 'min:0'],
            'bot_tag' => ['nullable', 'string', 'max:128'],
        ]);

        $previous = Cache::get('discord_bot:heartbeat');
        $snapshot = [
            'guild_id' => $validated['guild_id'] ?? null,
            'status' => $validated['status'],
            'latency_ms' => $validated['latency_ms'] ?? null,
            'guild_count' => $validated['guild_count'] ?? null,
            'uptime_seconds' => $validated['uptime_seconds'] ?? null,
            'bot_tag' => $validated['bot_tag'] ?? null,
            'received_at' => now()->utc()->toIso8601String(),
        ];

        Cache::put('discord_bot:heartbeat', $snapshot, now()->addMinutes(5));

        $statusChanged = ! is_array($previous) || ($previous['status'] ?? null) !== $validated['status'];
        $lastLoggedAt = Cache::get('discord_bot:last_heartbeat_event_at');
        $shouldPersistEvent = $statusChanged || ! is_int($lastLoggedAt) || (time() - $lastLoggedAt) >= 300;

        if ($shouldPersistEvent) {
            BotEvent::query()->create([
                'guild_id' => $validated['guild_id'] ?? null,
                'event_type' => 'bot.heartbeat',
                'status' => $validated['status'],
                'latency_ms' => $validated['latency_ms'] ?? null,
                'payload_json' => $snapshot,
                'created_at' => now()->utc(),
            ]);

            Cache::put('discord_bot:last_heartbeat_event_at', time(), now()->addMinutes(10));
        }

        return response()->json([
            'acknowledged' => true,
            'received_at' => $snapshot['received_at'],
        ]);
    }

    public function ingestEvent(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'event_type' => ['required', 'string', 'max:64'],
            'guild_id' => ['nullable', 'string', 'max:32'],
            'status' => ['nullable', 'string', 'max:32'],
            'latency_ms' => ['nullable', 'integer', 'min:0', 'max:60000'],
            'payload' => ['nullable', 'array'],
        ]);

        $idempotencyKey = $request->header('X-Idempotency-Key');
        if (is_string($idempotencyKey) && $idempotencyKey !== '') {
            if (! Cache::add("discord_bot_idempotency:{$idempotencyKey}", true, now()->addMinutes(10))) {
                return response()->json([
                    'acknowledged' => true,
                    'duplicate' => true,
                ]);
            }
        }

        $event = BotEvent::query()->create([
            'guild_id' => $validated['guild_id'] ?? null,
            'event_type' => $validated['event_type'],
            'status' => $validated['status'] ?? 'ok',
            'latency_ms' => $validated['latency_ms'] ?? null,
            'payload_json' => $validated['payload'] ?? null,
            'created_at' => now()->utc(),
        ]);

        if (in_array($validated['event_type'], ['bot.error', 'bot.disconnected', 'bot.invalid_token'], true)) {
            $this->auditLogger->record(
                action: $validated['event_type'],
                resourceType: BotEvent::class,
                resourceId: (string) $event->getKey(),
                after: $validated['payload'] ?? ['status' => $validated['status'] ?? 'error'],
                result: 'failure',
                actorType: 'bot',
                actorId: 'discord-bot',
                actorName: 'Discord Bot',
                request: $request,
            );
        }

        return response()->json([
            'acknowledged' => true,
            'event_id' => $event->getKey(),
        ], 201);
    }
}
