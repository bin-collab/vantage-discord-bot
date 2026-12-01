<?php

namespace App\Services\Discord;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class DiscordBotClient
{
    /**
     * @return array<string, mixed>
     */
    public function triggerSync(?string $guildId = null): array
    {
        return $this->post('/actions/sync-now', [
            'guild_id' => $guildId ?? config('discord.guild_id'),
        ]);
    }

    /**
     * @param  list<string>  $addRoleIds
     * @param  list<string>  $removeRoleIds
     * @return array<string, mixed>
     */
    public function syncMemberRoles(
        string $guildId,
        string $discordUserId,
        array $addRoleIds,
        array $removeRoleIds,
    ): array {
        return $this->post('/actions/sync-member-roles', [
            'guild_id' => $guildId,
            'discord_user_id' => $discordUserId,
            'add_role_ids' => array_values($addRoleIds),
            'remove_role_ids' => array_values($removeRoleIds),
        ]);
    }

    /**
     * @param  list<array{role_id: string, access_mode: string}>  $overwrites
     * @return array<string, mixed>
     */
    public function syncChannelPermissions(
        string $guildId,
        string $channelId,
        array $overwrites,
    ): array {
        return $this->post('/actions/sync-channel-permissions', [
            'guild_id' => $guildId,
            'channel_id' => $channelId,
            'overwrites' => $overwrites,
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function createChannel(string $guildId, array $payload): array
    {
        return $this->post('/actions/create-channel', [
            'guild_id' => $guildId,
            ...$payload,
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function updateChannel(string $guildId, string $channelId, array $payload): array
    {
        return $this->post('/actions/update-channel', [
            'guild_id' => $guildId,
            'channel_id' => $channelId,
            ...$payload,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function deleteChannel(string $guildId, string $channelId, string $reason = 'PCMS admin deleted channel'): array
    {
        return $this->post('/actions/delete-channel', [
            'guild_id' => $guildId,
            'channel_id' => $channelId,
            'reason' => $reason,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function removeMemberTimeout(string $guildId, string $discordUserId, string $reason = 'PCMS review'): array
    {
        return $this->post('/actions/remove-timeout', [
            'guild_id' => $guildId,
            'discord_user_id' => $discordUserId,
            'reason' => $reason,
        ]);
    }

    /**
     * @param  array<string, mixed>|null  $embed
     * @return array<string, mixed>
     */
    public function sendChannelMessage(
        string $guildId,
        string $channelId,
        string $content,
        bool $pin = false,
        bool $unpinPrevious = false,
        ?array $embed = null,
    ): array {
        return $this->post('/actions/send-message', [
            'guild_id' => $guildId,
            'channel_id' => $channelId,
            'content' => $content,
            'pin' => $pin,
            'unpin_previous' => $unpinPrevious,
            'embed' => $embed,
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function createTicketThread(string $guildId, string $channelId, array $payload): array
    {
        return $this->post('/actions/create-ticket-thread', [
            'guild_id' => $guildId,
            'channel_id' => $channelId,
            ...$payload,
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    protected function post(string $path, array $payload): array
    {
        $baseUrl = rtrim((string) config('discord.bot.control_url', 'http://127.0.0.1:3100'), '/');
        $secret = (string) config('discord.internal_api.secret', '');

        if ($secret === '') {
            throw new RuntimeException('DISCORD_INTERNAL_API_SECRET is not configured.');
        }

        $rawBody = json_encode($payload, JSON_THROW_ON_ERROR);
        $timestamp = (string) time();
        $nonce = (string) Str::uuid();
        $signature = hash_hmac('sha256', "{$timestamp}.{$nonce}.{$rawBody}", $secret);

        $response = Http::timeout(15)
            ->withHeaders([
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
                'X-Bot-Timestamp' => $timestamp,
                'X-Bot-Nonce' => $nonce,
                'X-Bot-Signature' => $signature,
            ])
            ->withBody($rawBody, 'application/json')
            ->post("{$baseUrl}{$path}");

        if ($response->failed()) {
            throw new RuntimeException("Bot control request {$path} failed ({$response->status()}): {$response->body()}");
        }

        /** @var array<string, mixed> $decoded */
        $decoded = $response->json() ?? [];

        return $decoded;
    }
}
