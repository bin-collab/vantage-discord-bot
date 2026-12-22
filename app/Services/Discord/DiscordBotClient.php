<?php

namespace App\Services\Discord;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class DiscordBotClient
{
    /**
     * Fetch a read-only snapshot of the target guild from the Bot without writing to Discord.
     *
     * @return array<string, mixed>
     */
    public function fetchSnapshot(?string $guildId = null, bool $includeMembers = true): array
    {
        return $this->post('/actions/sync-now', [
            'guild_id' => $guildId ?? config('discord.guild_id'),
            'return_snapshot' => true,
            'include_members' => $includeMembers,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function triggerSync(?string $guildId = null, bool $includeMembers = true): array
    {
        $response = $this->fetchSnapshot($guildId, $includeMembers);

        if (! is_array($response['structure'] ?? null)) {
            return $response;
        }

        $syncService = app(DiscordSyncService::class);
        $server = $syncService->ingestStructure($response['structure']);

        $membersSynced = 0;
        $members = is_array($response['members'] ?? null) ? $response['members'] : [];
        if ($members !== []) {
            foreach (array_chunk($members, 100) as $index => $batch) {
                $res = $syncService->ingestMembers([
                    'guild_id' => $server->guild_id,
                    'guild_name' => $server->name,
                    'event_type' => $index === 0 ? 'full_sync' : 'member_update',
                    'members' => $batch,
                ]);
                $membersSynced += (int) ($res['synced'] ?? count($batch));
            }
        }

        return [
            'guild_id' => $server->guild_id,
            'guild_name' => $server->name,
            'channels_synced' => count($response['structure']['channels'] ?? []),
            'roles_synced' => count($response['structure']['roles'] ?? []),
            'members_synced' => $membersSynced,
        ];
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
     * @param  list<string>  $managedRoleIds
     * @return array<string, mixed>
     */
    public function syncChannelPermissions(
        string $guildId,
        string $channelId,
        array $overwrites,
        bool $restrictEveryone = false,
        array $managedRoleIds = [],
    ): array {
        return $this->post('/actions/sync-channel-permissions', [
            'guild_id' => $guildId,
            'channel_id' => $channelId,
            'overwrites' => $overwrites,
            'restrict_everyone' => $restrictEveryone,
            'managed_role_ids' => array_values($managedRoleIds),
        ]);
    }

    /**
     * Ensure a Discord role exists on the guild (create if missing) and return its metadata.
     *
     * @return array<string, mixed>
     */
    public function ensureRole(string $guildId, string $name, int $color = 0): array
    {
        return $this->post('/actions/ensure-role', [
            'guild_id' => $guildId,
            'name' => $name,
            'color' => $color,
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function createRole(string $guildId, array $payload): array
    {
        return $this->post('/actions/create-role', [
            'guild_id' => $guildId,
            ...$payload,
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function updateRole(string $guildId, string $roleId, array $payload): array
    {
        return $this->post('/actions/update-role', [
            'guild_id' => $guildId,
            'role_id' => $roleId,
            ...$payload,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function deleteRole(string $guildId, string $roleId, string $reason = 'PCMS admin deleted role'): array
    {
        return $this->post('/actions/delete-role', [
            'guild_id' => $guildId,
            'role_id' => $roleId,
            'reason' => $reason,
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
     * @return array<string, mixed>
     */
    public function kickMember(string $guildId, string $discordUserId, string $reason = 'PCMS admin kicked member'): array
    {
        return $this->post('/actions/kick-member', [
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
     * @return array<string, mixed>
     */
    public function sendDirectMessage(string $guildId, string $discordUserId, string $content): array
    {
        return $this->post('/actions/send-dm', [
            'guild_id' => $guildId,
            'discord_user_id' => $discordUserId,
            'content' => $content,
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
