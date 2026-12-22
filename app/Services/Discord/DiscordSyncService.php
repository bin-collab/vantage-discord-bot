<?php

namespace App\Services\Discord;

use App\Enums\ChannelAccessMode;
use App\Enums\MemberStatus;
use App\Models\ChannelAccessRule;
use App\Models\DiscordChannel;
use App\Models\DiscordRole;
use App\Models\DiscordServer;
use App\Models\LevelRoleMapping;
use App\Models\Partner;
use App\Models\PartnerLevel;
use App\Models\TicketCategory;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

class DiscordSyncService
{
    public function __construct(
        public DiscordBotClient $botClient,
        public AuditLogger $auditLogger,
    ) {}

    /**
     * Upsert guild, channels, and roles from a Bot snapshot payload.
     *
     * @param  array<string, mixed>  $payload
     */
    public function ingestStructure(array $payload): DiscordServer
    {
        $now = now()->utc();

        return DB::transaction(function () use ($payload, $now): DiscordServer {
            /** @var array<string, mixed> $guildData */
            $guildData = $payload['guild'];

            $server = DiscordServer::query()->updateOrCreate(
                ['guild_id' => (string) $guildData['guild_id']],
                [
                    'name' => (string) $guildData['name'],
                    'icon_hash' => $guildData['icon_hash'] ?? null,
                    'member_count' => (int) ($guildData['member_count'] ?? 0),
                    'is_active' => true,
                    'last_synced_at' => $now,
                ],
            );

            if (is_array($payload['channels'] ?? null)) {
                $seenChannelIds = [];
                foreach ($payload['channels'] as $channelData) {
                    $channelId = (string) $channelData['channel_id'];
                    $seenChannelIds[] = $channelId;

                    DiscordChannel::query()->updateOrCreate(
                        ['channel_id' => $channelId],
                        [
                            'server_id' => $server->getKey(),
                            'parent_id' => isset($channelData['parent_id']) ? (string) $channelData['parent_id'] : null,
                            'name' => (string) $channelData['name'],
                            'channel_type' => (string) ($channelData['channel_type'] ?? 'text'),
                            'topic' => $channelData['topic'] ?? null,
                            'position' => (int) ($channelData['position'] ?? 0),
                            'is_active' => true,
                            'synced_at' => $now,
                        ],
                    );
                }

                if (($payload['full_sync'] ?? false) === true) {
                    DiscordChannel::query()
                        ->where('server_id', $server->getKey())
                        ->whereNotIn('channel_id', $seenChannelIds)
                        ->update(['is_active' => false, 'synced_at' => $now]);
                }
            }

            if (is_array($payload['roles'] ?? null)) {
                $seenRoleIds = [];
                foreach ($payload['roles'] as $roleData) {
                    $roleId = (string) $roleData['role_id'];
                    $seenRoleIds[] = $roleId;

                    DiscordRole::query()->updateOrCreate(
                        ['role_id' => $roleId],
                        [
                            'server_id' => $server->getKey(),
                            'name' => (string) $roleData['name'],
                            'color' => (int) ($roleData['color'] ?? 0),
                            'position' => (int) ($roleData['position'] ?? 0),
                            'is_managed' => (bool) ($roleData['is_managed'] ?? false),
                            'is_active' => true,
                            'synced_at' => $now,
                        ],
                    );
                }

                if (($payload['full_sync'] ?? false) === true) {
                    DiscordRole::query()
                        ->where('server_id', $server->getKey())
                        ->whereNotIn('role_id', $seenRoleIds)
                        ->update(['is_active' => false, 'synced_at' => $now]);
                }
            }

            return $server;
        });
    }

    /**
     * Switch the local database to a new Discord server by pulling a read-only snapshot
     * and deleting old servers and their cascaded records without pushing anything to Discord.
     *
     * @return array{guild_id: string, guild_name: string, removed_servers: int, channels_synced: int, roles_synced: int, members_synced: int}
     */
    public function switchServer(?string $targetGuildId = null, ?User $actor = null): array
    {
        $requestedGuildId = filled($targetGuildId)
            ? trim((string) $targetGuildId)
            : (string) config('discord.guild_id');

        if ($requestedGuildId === '') {
            throw new \RuntimeException('请先填写目标 Discord 服务器 ID (Guild ID)，或在 .env 中配置 DISCORD_GUILD_ID。');
        }

        // Pull the read-only snapshot first so local data is untouched if Bot/Discord fails.
        $snapshot = $this->botClient->fetchSnapshot($requestedGuildId, includeMembers: true);
        if (! is_array($snapshot['structure'] ?? null) || ! is_array($snapshot['structure']['guild'] ?? null)) {
            throw new \RuntimeException('未能从 Bot 获取目标服务器快照，请检查 Bot 是否已加入该服务器并正常运行。');
        }

        $resolvedGuildId = (string) ($snapshot['structure']['guild']['guild_id'] ?? $requestedGuildId);
        $members = is_array($snapshot['members'] ?? null) ? $snapshot['members'] : [];

        return DB::transaction(function () use ($snapshot, $resolvedGuildId, $members, $actor): array {
            $oldServers = DiscordServer::query()
                ->where('guild_id', '!=', $resolvedGuildId)
                ->get(['id', 'guild_id', 'name']);

            $removedGuildIds = $oldServers->pluck('guild_id')->all();
            $removedCount = $oldServers->count();

            if ($removedCount > 0) {
                DiscordServer::query()
                    ->whereIn('id', $oldServers->pluck('id')->all())
                    ->delete();
            }

            $server = $this->ingestStructure($snapshot['structure']);

            $membersSynced = 0;
            if ($members !== []) {
                foreach (array_chunk($members, 100) as $index => $batch) {
                    $res = $this->ingestMembers([
                        'guild_id' => $server->guild_id,
                        'guild_name' => $server->name,
                        'event_type' => $index === 0 ? 'full_sync' : 'member_update',
                        'members' => $batch,
                    ]);
                    $membersSynced += (int) ($res['synced'] ?? count($batch));
                }
            }

            $newChannelIds = DiscordChannel::query()
                ->where('server_id', $server->getKey())
                ->pluck('channel_id')
                ->all();

            TicketCategory::query()
                ->whereNotNull('default_channel_id')
                ->when(
                    $newChannelIds !== [],
                    fn ($query) => $query->whereNotIn('default_channel_id', $newChannelIds),
                )
                ->update(['default_channel_id' => null]);

            $channelsSynced = count($snapshot['structure']['channels'] ?? []);
            $rolesSynced = count($snapshot['structure']['roles'] ?? []);

            $this->auditLogger->record(
                action: 'discord.server_switched',
                resourceType: DiscordServer::class,
                resourceId: (string) $server->getKey(),
                before: ['removed_guild_ids' => $removedGuildIds],
                after: [
                    'guild_id' => $server->guild_id,
                    'guild_name' => $server->name,
                    'channels_synced' => $channelsSynced,
                    'roles_synced' => $rolesSynced,
                    'members_synced' => $membersSynced,
                ],
                actor: $actor,
            );

            return [
                'guild_id' => $server->guild_id,
                'guild_name' => $server->name,
                'removed_servers' => $removedCount,
                'channels_synced' => $channelsSynced,
                'roles_synced' => $rolesSynced,
                'members_synced' => $membersSynced,
            ];
        });
    }

    /**
     * Ingest member records or incremental member events from Bot.
     *
     * @param  array<string, mixed>  $payload
     * @return array{synced: int, drift: int, removed: int}
     */
    public function ingestMembers(array $payload): array
    {
        $now = now()->utc();
        $guildId = (string) $payload['guild_id'];
        $eventType = (string) ($payload['event_type'] ?? 'full_sync');

        $server = DiscordServer::query()->firstOrCreate(
            ['guild_id' => $guildId],
            ['name' => (string) ($payload['guild_name'] ?? "Server {$guildId}"), 'is_active' => true],
        );

        $mappings = LevelRoleMapping::query()
            ->where('server_id', $server->getKey())
            ->with('discordRole:id,role_id')
            ->get();

        $roleIdToLevelId = [];
        $levelIdToPrimaryRoleIds = [];
        foreach ($mappings as $mapping) {
            $discordRoleId = $mapping->discordRole?->role_id;
            if ($discordRoleId === null) {
                continue;
            }
            $roleIdToLevelId[$discordRoleId] = $mapping->partner_level_id;
            if ($mapping->is_primary) {
                $levelIdToPrimaryRoleIds[$mapping->partner_level_id][] = $discordRoleId;
            }
        }

        $syncedCount = 0;
        $driftCount = 0;
        $removedCount = 0;
        $seenUserIds = [];

        foreach ($payload['members'] as $memberData) {
            $discordUserId = (string) $memberData['discord_user_id'];
            $seenUserIds[] = $discordUserId;

            if ($eventType === 'member_remove') {
                $updated = Partner::query()
                    ->where('server_id', $server->getKey())
                    ->where('discord_user_id', $discordUserId)
                    ->update([
                        'member_status' => MemberStatus::Left->value,
                        'synced_at' => $now,
                    ]);
                $removedCount += $updated;

                continue;
            }

            /** @var list<string> $roleIds */
            $roleIds = array_values(array_map('strval', $memberData['role_ids'] ?? []));

            $partner = Partner::query()->firstOrNew([
                'server_id' => $server->getKey(),
                'discord_user_id' => $discordUserId,
            ]);

            $matchedLevelId = null;
            foreach ($roleIds as $roleId) {
                if (isset($roleIdToLevelId[$roleId])) {
                    $matchedLevelId = $roleIdToLevelId[$roleId];
                    break;
                }
            }

            if ($partner->partner_level_id === null && $matchedLevelId !== null) {
                $partner->partner_level_id = $matchedLevelId;
            }

            $syncStatus = 'synced';
            if ($partner->partner_level_id !== null && isset($levelIdToPrimaryRoleIds[$partner->partner_level_id])) {
                $expectedPrimaryRoles = $levelIdToPrimaryRoleIds[$partner->partner_level_id];
                $missingRoles = array_diff($expectedPrimaryRoles, $roleIds);
                if ($missingRoles !== []) {
                    $syncStatus = 'drift';
                    $driftCount++;
                }
            }

            $partner->fill([
                'username' => (string) $memberData['username'],
                'global_name' => $memberData['global_name'] ?? null,
                'nickname' => $memberData['nickname'] ?? null,
                'avatar_hash' => $memberData['avatar_hash'] ?? null,
                'discord_role_ids' => $roleIds,
                'member_status' => $partner->exists && $partner->member_status === MemberStatus::Banned
                    ? MemberStatus::Banned
                    : MemberStatus::Active,
                'sync_status' => $syncStatus,
                'sync_error' => $syncStatus === 'drift' ? 'Discord 实际身份组与后台等级映射不一致' : null,
                'joined_at' => isset($memberData['joined_at']) ? Carbon::parse((string) $memberData['joined_at'])->utc() : $partner->joined_at,
                'synced_at' => $now,
            ]);
            $partner->save();
            $syncedCount++;
        }

        if ($eventType === 'full_sync' && $seenUserIds !== []) {
            $removedCount += Partner::query()
                ->where('server_id', $server->getKey())
                ->where('member_status', MemberStatus::Active->value)
                ->whereNotIn('discord_user_id', $seenUserIds)
                ->update([
                    'member_status' => MemberStatus::Left->value,
                    'synced_at' => $now,
                ]);
        }

        return [
            'synced' => $syncedCount,
            'drift' => $driftCount,
            'removed' => $removedCount,
        ];
    }

    /**
     * Push the partner's assigned level roles to Discord via Bot control API.
     */
    public function syncPartnerRoles(Partner $partner, ?User $actor = null): void
    {
        $partner->loadMissing(['server', 'partnerLevel']);

        $guildId = $partner->server->guild_id;
        $mappings = LevelRoleMapping::query()
            ->where('server_id', $partner->server_id)
            ->with('discordRole:id,role_id')
            ->get();

        $allMappedRoleIds = $mappings
            ->map(fn (LevelRoleMapping $mapping): ?string => $mapping->discordRole?->role_id)
            ->filter()
            ->unique()
            ->values()
            ->all();

        $targetRoleIds = $partner->partner_level_id === null
            ? []
            : $mappings
                ->where('partner_level_id', $partner->partner_level_id)
                ->where('is_primary', true)
                ->map(fn (LevelRoleMapping $mapping): ?string => $mapping->discordRole?->role_id)
                ->filter()
                ->unique()
                ->values()
                ->all();

        $removeRoleIds = array_values(array_diff($allMappedRoleIds, $targetRoleIds));

        try {
            $result = $this->botClient->syncMemberRoles(
                guildId: $guildId,
                discordUserId: $partner->discord_user_id,
                addRoleIds: $targetRoleIds,
                removeRoleIds: $removeRoleIds,
            );

            $partner->forceFill([
                'discord_role_ids' => $result['role_ids'] ?? $targetRoleIds,
                'sync_status' => 'synced',
                'sync_error' => null,
                'synced_at' => now()->utc(),
            ])->save();

            $this->auditLogger->record(
                action: 'partner.roles_synced',
                resourceType: Partner::class,
                resourceId: (string) $partner->getKey(),
                after: [
                    'discord_user_id' => $partner->discord_user_id,
                    'partner_level_id' => $partner->partner_level_id,
                    'add_role_ids' => $targetRoleIds,
                    'remove_role_ids' => $removeRoleIds,
                ],
                actor: $actor,
                actorType: $actor !== null ? 'user' : 'system',
            );
        } catch (Throwable $exception) {
            $partner->forceFill([
                'sync_status' => 'failed',
                'sync_error' => $exception->getMessage(),
            ])->save();

            $this->auditLogger->record(
                action: 'partner.roles_sync_failed',
                resourceType: Partner::class,
                resourceId: (string) $partner->getKey(),
                after: ['error' => $exception->getMessage()],
                result: 'failure',
                actor: $actor,
                actorType: $actor !== null ? 'user' : 'system',
            );

            throw $exception;
        }
    }

    /**
     * Push channel tier permission overwrites to Discord and record sync state.
     */
    /**
     * Ensure each given partner level has an active Discord role and primary mapping on the server,
     * then sync Discord roles for normal partners in the newly mapped levels.
     *
     * @param  iterable<int, PartnerLevel>  $levels
     * @return array{roles_provisioned: int, members_synced: int}
     */
    public function ensureLevelRoleMappingsForServer(DiscordServer $server, iterable $levels, ?User $actor = null): array
    {
        $existingMappings = LevelRoleMapping::query()
            ->where('server_id', $server->getKey())
            ->with('discordRole:id,role_id,is_active')
            ->get()
            ->groupBy('partner_level_id');

        $provisionedLevelIds = [];

        foreach ($levels as $level) {
            $hasActiveMapping = $existingMappings
                ->get($level->getKey(), collect())
                ->contains(fn (LevelRoleMapping $mapping): bool => $mapping->discordRole !== null && $mapping->discordRole->is_active);

            if ($hasActiveMapping) {
                continue;
            }

            $roleRes = $this->botClient->ensureRole($server->guild_id, $level->name);
            $discordRole = DiscordRole::query()->updateOrCreate(
                ['role_id' => (string) $roleRes['role_id']],
                [
                    'server_id' => $server->getKey(),
                    'name' => (string) ($roleRes['name'] ?? $level->name),
                    'color' => (int) ($roleRes['color'] ?? 0),
                    'position' => (int) ($roleRes['position'] ?? 0),
                    'is_managed' => (bool) ($roleRes['is_managed'] ?? false),
                    'is_active' => true,
                    'synced_at' => now()->utc(),
                ],
            );

            LevelRoleMapping::query()->updateOrCreate(
                [
                    'server_id' => $server->getKey(),
                    'partner_level_id' => $level->getKey(),
                    'discord_role_id' => $discordRole->getKey(),
                ],
                [
                    'is_primary' => true,
                ],
            );

            $provisionedLevelIds[] = $level->getKey();
        }

        $membersSynced = 0;
        if ($provisionedLevelIds !== []) {
            $partners = Partner::query()
                ->where('server_id', $server->getKey())
                ->whereIn('partner_level_id', $provisionedLevelIds)
                ->where('member_status', MemberStatus::Active)
                ->whereNotNull('discord_user_id')
                ->get();

            foreach ($partners as $partner) {
                try {
                    $this->syncPartnerRoles($partner, $actor);
                    $membersSynced++;
                } catch (Throwable) {
                    // syncPartnerRoles already logs and records sync_error per partner.
                }
            }
        }

        return [
            'roles_provisioned' => count($provisionedLevelIds),
            'members_synced' => $membersSynced,
        ];
    }

    /**
     * Push channel access matrix overwrites to Discord and record sync status.
     */
    public function syncChannelPermissions(DiscordChannel $channel, ?User $actor = null): void
    {
        $channel->loadMissing('server');
        $rules = ChannelAccessRule::query()
            ->where('discord_channel_id', $channel->getKey())
            ->get();

        if ($rules->isNotEmpty() && $channel->server !== null) {
            $ruleLevels = PartnerLevel::query()
                ->whereIn('id', $rules->pluck('partner_level_id')->unique()->all())
                ->get();
            $this->ensureLevelRoleMappingsForServer($channel->server, $ruleLevels, $actor);
        }

        $mappings = LevelRoleMapping::query()
            ->where('server_id', $channel->server_id)
            ->with('discordRole:id,role_id')
            ->get()
            ->groupBy('partner_level_id');

        $overwrites = [];
        foreach ($rules as $rule) {
            $levelMappings = $mappings->get($rule->partner_level_id, collect());
            foreach ($levelMappings as $mapping) {
                $roleId = $mapping->discordRole?->role_id;
                if ($roleId === null) {
                    continue;
                }

                $overwrites[] = [
                    'role_id' => $roleId,
                    'access_mode' => $rule->access_mode instanceof ChannelAccessMode
                        ? $rule->access_mode->value
                        : (string) $rule->access_mode,
                ];
            }
        }

        $managedRoleIds = $mappings
            ->flatten(1)
            ->map(fn (LevelRoleMapping $mapping): ?string => $mapping->discordRole?->role_id)
            ->filter()
            ->unique()
            ->values()
            ->all();

        try {
            $this->botClient->syncChannelPermissions(
                guildId: $channel->server->guild_id,
                channelId: $channel->channel_id,
                overwrites: $overwrites,
                restrictEveryone: $overwrites !== [],
                managedRoleIds: $managedRoleIds,
            );

            $now = now()->utc();
            ChannelAccessRule::query()
                ->where('discord_channel_id', $channel->getKey())
                ->update([
                    'sync_status' => 'synced',
                    'last_synced_at' => $now,
                    'last_error' => null,
                ]);

            $this->auditLogger->record(
                action: 'channel.permissions_synced',
                resourceType: DiscordChannel::class,
                resourceId: (string) $channel->getKey(),
                after: [
                    'channel_id' => $channel->channel_id,
                    'overwrites' => $overwrites,
                ],
                actor: $actor,
                actorType: $actor !== null ? 'user' : 'system',
            );
        } catch (Throwable $exception) {
            ChannelAccessRule::query()
                ->where('discord_channel_id', $channel->getKey())
                ->update([
                    'sync_status' => 'failed',
                    'last_error' => $exception->getMessage(),
                ]);

            $this->auditLogger->record(
                action: 'channel.permissions_sync_failed',
                resourceType: DiscordChannel::class,
                resourceId: (string) $channel->getKey(),
                after: ['error' => $exception->getMessage()],
                result: 'failure',
                actor: $actor,
                actorType: $actor !== null ? 'user' : 'system',
            );

            throw $exception;
        }
    }

    /**
     * Kick a partner from the Discord server and mark them as left locally.
     */
    public function kickPartner(Partner $partner, ?User $actor = null, ?string $reason = null): void
    {
        $partner->loadMissing('server');
        if ($partner->server === null) {
            throw new \RuntimeException('未找到该合作伙伴关联的 Discord 服务器。');
        }

        $before = [
            'member_status' => $partner->member_status->value,
            'discord_role_ids' => $partner->discord_role_ids ?? [],
        ];

        $kickReason = filled($reason) ? (string) $reason : 'PCMS admin kicked member';

        $this->botClient->kickMember(
            guildId: $partner->server->guild_id,
            discordUserId: $partner->discord_user_id,
            reason: $kickReason,
        );

        $now = now()->utc();
        $partner->forceFill([
            'member_status' => MemberStatus::Left,
            'discord_role_ids' => [],
            'sync_status' => 'synced',
            'sync_error' => null,
            'synced_at' => $now,
        ])->save();

        $this->auditLogger->record(
            action: 'partner.kicked',
            resourceType: Partner::class,
            resourceId: (string) $partner->getKey(),
            before: $before,
            after: [
                'member_status' => MemberStatus::Left->value,
                'reason' => $kickReason,
            ],
            actor: $actor,
        );
    }

    /**
     * Create a channel on Discord first, then mirror it into the local database.
     *
     * @param  array{name: string, channel_type: string, parent_id?: string|null, topic?: string|null}  $data
     */
    public function createDiscordChannel(array $data, ?User $actor = null): DiscordChannel
    {
        $server = DiscordServer::query()->where('is_active', true)->first();
        if ($server === null) {
            throw new \RuntimeException('尚未同步任何活跃的 Discord 服务器，请先启动 Bot 完成连接。');
        }

        $result = $this->botClient->createChannel($server->guild_id, [
            'name' => (string) $data['name'],
            'channel_type' => (string) ($data['channel_type'] ?? 'text'),
            'parent_id' => filled($data['parent_id'] ?? null) ? (string) $data['parent_id'] : null,
            'topic' => $data['topic'] ?? null,
        ]);

        $channel = DiscordChannel::query()->updateOrCreate(
            ['channel_id' => (string) $result['channel_id']],
            [
                'server_id' => $server->getKey(),
                'parent_id' => $result['parent_id'] ?? null,
                'name' => (string) ($result['name'] ?? $data['name']),
                'channel_type' => (string) ($result['channel_type'] ?? $data['channel_type'] ?? 'text'),
                'topic' => $result['topic'] ?? ($data['topic'] ?? null),
                'position' => (int) ($result['position'] ?? 0),
                'is_active' => true,
                'synced_at' => now()->utc(),
            ],
        );

        $this->auditLogger->record(
            action: 'channel.created',
            resourceType: DiscordChannel::class,
            resourceId: (string) $channel->getKey(),
            after: [
                'channel_id' => $channel->channel_id,
                'name' => $channel->name,
                'channel_type' => $channel->channel_type,
                'parent_id' => $channel->parent_id,
            ],
            actor: $actor,
        );

        return $channel;
    }

    /**
     * Push channel metadata changes (name, parent category, topic) to Discord and persist locally.
     *
     * @param  array{name?: string, parent_id?: string|null, topic?: string|null}  $data
     */
    public function updateDiscordChannel(DiscordChannel $channel, array $data, ?User $actor = null): DiscordChannel
    {
        $channel->loadMissing('server');
        $before = [
            'name' => $channel->name,
            'parent_id' => $channel->parent_id,
            'topic' => $channel->topic,
        ];

        $rawParentId = array_key_exists('parent_id', $data) ? $data['parent_id'] : $channel->parent_id;
        $updates = [
            'name' => (string) ($data['name'] ?? $channel->name),
            'parent_id' => filled($rawParentId) ? (string) $rawParentId : null,
            'topic' => array_key_exists('topic', $data) ? $data['topic'] : $channel->topic,
        ];

        if ($channel->is_active && $channel->server !== null) {
            $result = $this->botClient->updateChannel($channel->server->guild_id, $channel->channel_id, $updates);
            $updates['name'] = (string) ($result['name'] ?? $updates['name']);
            $updates['parent_id'] = $result['parent_id'] ?? $updates['parent_id'];
            $updates['topic'] = $result['topic'] ?? $updates['topic'];
            $updates['position'] = (int) ($result['position'] ?? $channel->position);
            $updates['synced_at'] = now()->utc();
        }

        $channel->forceFill($updates)->save();

        $this->auditLogger->record(
            action: 'channel.updated',
            resourceType: DiscordChannel::class,
            resourceId: (string) $channel->getKey(),
            before: $before,
            after: [
                'name' => $channel->name,
                'parent_id' => $channel->parent_id,
                'topic' => $channel->topic,
            ],
            actor: $actor,
        );

        return $channel;
    }

    /**
     * Delete channel on Discord (if still active) and remove the local mirror record.
     */
    public function deleteDiscordChannel(DiscordChannel $channel, ?User $actor = null): void
    {
        $channel->loadMissing('server');

        if ($channel->is_active && $channel->server !== null) {
            $this->botClient->deleteChannel(
                guildId: $channel->server->guild_id,
                channelId: $channel->channel_id,
            );
        }

        $snapshot = [
            'channel_id' => $channel->channel_id,
            'name' => $channel->name,
            'channel_type' => $channel->channel_type,
        ];
        $resourceId = (string) $channel->getKey();

        $channel->delete();

        $this->auditLogger->record(
            action: 'channel.deleted',
            resourceType: DiscordChannel::class,
            resourceId: $resourceId,
            before: $snapshot,
            actor: $actor,
        );
    }

    /**
     * Create a role on Discord first, then mirror it locally.
     *
     * @param  array{name: string, color?: int|string|null}  $data
     */
    public function createDiscordRole(array $data, ?User $actor = null): DiscordRole
    {
        $server = DiscordServer::query()->where('is_active', true)->first();
        if ($server === null) {
            throw new \RuntimeException('尚未同步任何活跃的 Discord 服务器，请先启动 Bot 完成连接。');
        }

        $colorInt = self::parseColorToInt($data['color'] ?? 0);
        $result = $this->botClient->createRole($server->guild_id, [
            'name' => (string) $data['name'],
            'color' => $colorInt,
        ]);

        $role = DiscordRole::query()->updateOrCreate(
            ['role_id' => (string) $result['role_id']],
            [
                'server_id' => $server->getKey(),
                'name' => (string) ($result['name'] ?? $data['name']),
                'color' => (int) ($result['color'] ?? $colorInt),
                'position' => (int) ($result['position'] ?? 0),
                'is_managed' => (bool) ($result['is_managed'] ?? false),
                'is_active' => true,
                'synced_at' => now()->utc(),
            ],
        );

        $this->auditLogger->record(
            action: 'role.created',
            resourceType: DiscordRole::class,
            resourceId: (string) $role->getKey(),
            after: [
                'role_id' => $role->role_id,
                'name' => $role->name,
                'color' => $role->color,
            ],
            actor: $actor,
        );

        return $role;
    }

    /**
     * Update a role on Discord and persist locally.
     *
     * @param  array{name?: string, color?: int|string|null}  $data
     */
    public function updateDiscordRole(DiscordRole $role, array $data, ?User $actor = null): DiscordRole
    {
        if ($role->is_managed) {
            throw new \RuntimeException('系统托管身份组不支持修改。');
        }

        $role->loadMissing('server');
        $before = [
            'name' => $role->name,
            'color' => $role->color,
        ];

        $colorInt = array_key_exists('color', $data)
            ? self::parseColorToInt($data['color'])
            : (int) $role->color;

        $updates = [
            'name' => (string) ($data['name'] ?? $role->name),
            'color' => $colorInt,
        ];

        if ($role->is_active && $role->server !== null) {
            $result = $this->botClient->updateRole($role->server->guild_id, $role->role_id, $updates);
            $updates['name'] = (string) ($result['name'] ?? $updates['name']);
            $updates['color'] = (int) ($result['color'] ?? $updates['color']);
            $updates['position'] = (int) ($result['position'] ?? $role->position);
            $updates['synced_at'] = now()->utc();
        }

        $role->forceFill($updates)->save();

        $this->auditLogger->record(
            action: 'role.updated',
            resourceType: DiscordRole::class,
            resourceId: (string) $role->getKey(),
            before: $before,
            after: [
                'name' => $role->name,
                'color' => $role->color,
            ],
            actor: $actor,
        );

        return $role;
    }

    /**
     * Delete a role on Discord (if active) and remove the local mirror record.
     */
    public function deleteDiscordRole(DiscordRole $role, ?User $actor = null): void
    {
        if ($role->is_managed) {
            throw new \RuntimeException('系统托管身份组不支持删除。');
        }

        $role->loadMissing('server');

        if ($role->is_active && $role->server !== null) {
            $this->botClient->deleteRole(
                guildId: $role->server->guild_id,
                roleId: $role->role_id,
            );
        }

        $snapshot = [
            'role_id' => $role->role_id,
            'name' => $role->name,
            'color' => $role->color,
        ];
        $resourceId = (string) $role->getKey();

        $role->delete();

        $this->auditLogger->record(
            action: 'role.deleted',
            resourceType: DiscordRole::class,
            resourceId: $resourceId,
            before: $snapshot,
            actor: $actor,
        );
    }

    public static function parseColorToInt(int|string|null $color): int
    {
        if (is_int($color)) {
            return max(0, min(0xFFFFFF, $color));
        }

        $hex = ltrim(trim((string) $color), '#');
        if ($hex === '' || ! ctype_xdigit($hex)) {
            return 0;
        }

        return max(0, min(0xFFFFFF, (int) hexdec(substr($hex, 0, 6))));
    }

    public static function formatColorToHex(?int $color): ?string
    {
        if ($color === null || $color <= 0) {
            return null;
        }

        return sprintf('#%06X', min(0xFFFFFF, $color));
    }
}
