<?php

namespace App\Http\Controllers\Api\Internal;

use App\Http\Controllers\Controller;
use App\Models\DiscordServer;
use App\Models\LevelRoleMapping;
use App\Models\Partner;
use App\Services\Discord\DiscordSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DiscordSyncController extends Controller
{
    public function __construct(public DiscordSyncService $syncService) {}

    public function structureSync(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'full_sync' => ['sometimes', 'boolean'],
            'guild' => ['required', 'array'],
            'guild.guild_id' => ['required', 'string', 'max:32'],
            'guild.name' => ['required', 'string', 'max:255'],
            'guild.icon_hash' => ['nullable', 'string', 'max:255'],
            'guild.member_count' => ['nullable', 'integer', 'min:0'],
            'channels' => ['nullable', 'array'],
            'channels.*.channel_id' => ['required', 'string', 'max:32'],
            'channels.*.parent_id' => ['nullable', 'string', 'max:32'],
            'channels.*.name' => ['required', 'string', 'max:255'],
            'channels.*.channel_type' => ['nullable', 'string', 'max:32'],
            'channels.*.topic' => ['nullable', 'string'],
            'channels.*.position' => ['nullable', 'integer'],
            'roles' => ['nullable', 'array'],
            'roles.*.role_id' => ['required', 'string', 'max:32'],
            'roles.*.name' => ['required', 'string', 'max:255'],
            'roles.*.color' => ['nullable', 'integer', 'min:0'],
            'roles.*.position' => ['nullable', 'integer'],
            'roles.*.is_managed' => ['nullable', 'boolean'],
        ]);

        $server = $this->syncService->ingestStructure($validated);

        return response()->json([
            'acknowledged' => true,
            'server_id' => $server->getKey(),
            'channels_count' => $server->channels()->where('is_active', true)->count(),
            'roles_count' => $server->roles()->where('is_active', true)->count(),
        ]);
    }

    public function memberSync(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'guild_id' => ['required', 'string', 'max:32'],
            'guild_name' => ['nullable', 'string', 'max:255'],
            'event_type' => ['nullable', 'string', 'in:full_sync,member_add,member_update,member_remove'],
            'members' => ['required', 'array'],
            'members.*.discord_user_id' => ['required', 'string', 'max:32'],
            'members.*.username' => ['required_unless:event_type,member_remove', 'string', 'max:255'],
            'members.*.global_name' => ['nullable', 'string', 'max:255'],
            'members.*.nickname' => ['nullable', 'string', 'max:255'],
            'members.*.avatar_hash' => ['nullable', 'string', 'max:255'],
            'members.*.role_ids' => ['nullable', 'array'],
            'members.*.role_ids.*' => ['string', 'max:32'],
            'members.*.joined_at' => ['nullable', 'string'],
        ]);

        $summary = $this->syncService->ingestMembers($validated);

        $welcomeDelivery = null;
        $assignRoleId = null;
        if (($validated['event_type'] ?? null) === 'member_add' && isset($validated['members'][0])) {
            $server = DiscordServer::query()
                ->where('guild_id', $validated['guild_id'])
                ->where('is_active', true)
                ->first();

            $firstMember = $validated['members'][0];
            $discordUserId = (string) $firstMember['discord_user_id'];
            $username = (string) ($firstMember['username'] ?? $discordUserId);

            if ($server !== null && filled($server->default_join_role_id)) {
                $assignRoleId = (string) $server->default_join_role_id;

                $mappedLevelId = LevelRoleMapping::query()
                    ->where('server_id', $server->getKey())
                    ->whereHas('discordRole', fn ($q) => $q->where('role_id', $assignRoleId))
                    ->value('partner_level_id');

                $partner = Partner::query()
                    ->where('server_id', $server->getKey())
                    ->where('discord_user_id', $discordUserId)
                    ->first();

                if ($partner !== null) {
                    $roles = is_array($partner->discord_role_ids) ? $partner->discord_role_ids : [];
                    if (! in_array($assignRoleId, $roles, true)) {
                        $roles[] = $assignRoleId;
                    }
                    $updates = ['discord_role_ids' => array_values($roles)];
                    if ($mappedLevelId !== null && $partner->partner_level_id === null) {
                        $updates['partner_level_id'] = $mappedLevelId;
                    }
                    $partner->forceFill($updates)->save();
                }
            }

            if ($server !== null && $server->welcome_enabled) {
                $mode = (string) ($server->welcome_delivery_mode ?: 'channel');
                if ($mode !== 'channel' || filled($server->welcome_channel_id)) {
                    $welcomeDelivery = [
                        'mode' => $mode,
                        'discord_user_id' => $discordUserId,
                        'channel_id' => filled($server->welcome_channel_id) ? (string) $server->welcome_channel_id : null,
                        'content' => $server->renderWelcomeMessage($discordUserId, $username),
                    ];
                }
            }
        }

        return response()->json([
            'acknowledged' => true,
            ...$summary,
            'welcome_delivery' => $welcomeDelivery,
            'assign_role_id' => $assignRoleId,
        ]);
    }
}
