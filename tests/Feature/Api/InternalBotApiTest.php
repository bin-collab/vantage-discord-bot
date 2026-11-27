<?php

namespace Tests\Feature\Api;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Tests\TestCase;

class InternalBotApiTest extends TestCase
{
    use RefreshDatabase;

    private string $secret = 'test-internal-api-secret-value';

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('discord.internal_api.secret', $this->secret);
        config()->set('discord.internal_api.timestamp_tolerance_seconds', 300);
    }

    public function test_missing_signature_headers_returns_unauthorized_and_logs_audit(): void
    {
        $this->getJson('/api/internal/bot/health')
            ->assertUnauthorized();

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'bot.internal_api.unauthorized',
            'result' => 'failure',
            'actor_type' => 'bot',
        ]);
    }

    public function test_invalid_signature_and_expired_timestamp_are_rejected(): void
    {
        $this->getJson('/api/internal/bot/health', [
            'X-Bot-Timestamp' => (string) time(),
            'X-Bot-Nonce' => (string) Str::uuid(),
            'X-Bot-Signature' => 'invalid-signature',
        ])->assertUnauthorized();

        $expiredTimestamp = (string) (time() - 600);
        $nonce = (string) Str::uuid();
        $sig = hash_hmac('sha256', "{$expiredTimestamp}.{$nonce}.", $this->secret);

        $this->getJson('/api/internal/bot/health', [
            'X-Bot-Timestamp' => $expiredTimestamp,
            'X-Bot-Nonce' => $nonce,
            'X-Bot-Signature' => $sig,
        ])->assertUnauthorized();
    }

    public function test_replay_nonce_is_rejected(): void
    {
        $headers = $this->signedHeaders('');

        $this->getJson('/api/internal/bot/health', $headers)->assertOk();
        $this->getJson('/api/internal/bot/health', $headers)->assertUnauthorized();
    }

    public function test_signed_heartbeat_updates_cache_and_persists_bot_event(): void
    {
        $payload = [
            'guild_id' => '123456789012345678',
            'status' => 'online',
            'latency_ms' => 42,
            'guild_count' => 1,
            'uptime_seconds' => 120,
            'bot_tag' => 'VantageBot#0001',
        ];

        $raw = json_encode($payload, JSON_THROW_ON_ERROR);

        $this->postJson('/api/internal/bot/heartbeat', $payload, $this->signedHeaders($raw))
            ->assertOk()
            ->assertJson(['acknowledged' => true]);

        $this->assertDatabaseHas('bot_events', [
            'event_type' => 'bot.heartbeat',
            'status' => 'online',
            'latency_ms' => 42,
        ]);

        $cached = Cache::get('discord_bot:heartbeat');
        $this->assertIsArray($cached);
        $this->assertSame('online', $cached['status']);
        $this->assertSame(42, $cached['latency_ms']);
    }

    public function test_signed_event_supports_idempotency_and_records_error_audit(): void
    {
        $payload = [
            'event_type' => 'bot.error',
            'guild_id' => '123456789012345678',
            'status' => 'error',
            'payload' => ['message' => 'Gateway timeout'],
        ];
        $raw = json_encode($payload, JSON_THROW_ON_ERROR);
        $idempotencyKey = (string) Str::uuid();

        $this->postJson('/api/internal/discord/events', $payload, [
            ...$this->signedHeaders($raw),
            'X-Idempotency-Key' => $idempotencyKey,
        ])->assertCreated()
            ->assertJson(['acknowledged' => true]);

        $this->postJson('/api/internal/discord/events', $payload, [
            ...$this->signedHeaders($raw),
            'X-Idempotency-Key' => $idempotencyKey,
        ])->assertOk()
            ->assertJson(['acknowledged' => true, 'duplicate' => true]);

        $this->assertDatabaseCount('bot_events', 1);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'bot.error',
            'result' => 'failure',
        ]);
    }

    public function test_high_frequency_bot_routes_have_higher_rate_limit_than_standard_routes(): void
    {
        $standardLimiter = RateLimiter::limiter('internal-bot-standard');
        $highLimiter = RateLimiter::limiter('internal-bot-high');

        $this->assertNotNull($standardLimiter);
        $this->assertNotNull($highLimiter);

        $request = Request::create('/api/internal/bot/health', 'GET');
        $request->server->set('REMOTE_ADDR', '127.0.0.1');

        $standardLimit = $standardLimiter($request);
        $highLimit = $highLimiter($request);

        $this->assertSame(120, $standardLimit->maxAttempts);
        $this->assertSame(1200, $highLimit->maxAttempts);

        $standardKey = md5('internal-bot-standard'.$standardLimit->key);
        for ($i = 0; $i < 120; $i++) {
            RateLimiter::hit($standardKey, 60);
        }

        $this->getJson('/api/internal/bot/health', $this->signedHeaders(''))
            ->assertStatus(429);

        $eventPayload = [
            'event_type' => 'bot.ready',
            'guild_id' => '123456789012345678',
            'status' => 'online',
        ];
        $raw = json_encode($eventPayload, JSON_THROW_ON_ERROR);

        $this->postJson('/api/internal/discord/events', $eventPayload, $this->signedHeaders($raw))
            ->assertCreated();
    }

    /**
     * @return array<string, string>
     */
    private function signedHeaders(string $rawBody): array
    {
        $timestamp = (string) time();
        $nonce = (string) Str::uuid();
        $signature = hash_hmac('sha256', "{$timestamp}.{$nonce}.{$rawBody}", $this->secret);

        return [
            'X-Bot-Timestamp' => $timestamp,
            'X-Bot-Nonce' => $nonce,
            'X-Bot-Signature' => $signature,
        ];
    }
}
