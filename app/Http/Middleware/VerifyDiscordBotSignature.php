<?php

namespace App\Http\Middleware;

use App\Services\Audit\AuditLogger;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class VerifyDiscordBotSignature
{
    public function __construct(public AuditLogger $auditLogger) {}

    public function handle(Request $request, Closure $next): Response
    {
        $secret = (string) config('discord.internal_api.secret', '');
        if ($secret === '') {
            return response()->json(['message' => 'Internal API secret is not configured.'], 503);
        }

        $timestamp = $request->header('X-Bot-Timestamp');
        $nonce = $request->header('X-Bot-Nonce');
        $signature = $request->header('X-Bot-Signature');

        if (! is_string($timestamp) || ! ctype_digit($timestamp) || ! is_string($nonce) || $nonce === '' || ! is_string($signature) || $signature === '') {
            return $this->unauthorized($request, 'Missing signature headers.');
        }

        $tolerance = max(1, (int) config('discord.internal_api.timestamp_tolerance_seconds', 300));
        if (abs(time() - (int) $timestamp) > $tolerance) {
            return $this->unauthorized($request, 'Timestamp outside allowed window.');
        }

        if (! Cache::add("discord_bot_nonce:{$nonce}", true, $tolerance)) {
            return $this->unauthorized($request, 'Replay nonce detected.');
        }

        $rawBody = in_array($request->method(), ['GET', 'HEAD'], true) ? '' : $request->getContent();
        $payload = "{$timestamp}.{$nonce}.{$rawBody}";
        $expectedSignature = hash_hmac('sha256', $payload, $secret);

        if (! hash_equals($expectedSignature, $signature)) {
            return $this->unauthorized($request, 'Invalid signature.');
        }

        return $next($request);
    }

    private function unauthorized(Request $request, string $reason): Response
    {
        $this->auditLogger->record(
            action: 'bot.internal_api.unauthorized',
            resourceType: 'internal_api',
            resourceId: $request->path(),
            after: ['reason' => $reason],
            result: 'failure',
            actorType: 'bot',
            actorId: 'discord-bot',
            actorName: 'Discord Bot',
            request: $request,
        );

        return response()->json(['message' => $reason], 401);
    }
}
