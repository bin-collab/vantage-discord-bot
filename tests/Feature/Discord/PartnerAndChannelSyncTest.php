<?php

namespace Tests\Feature\Discord;

use App\Enums\ChannelAccessMode;
use App\Enums\MemberStatus;
use App\Enums\StaffRole;
use App\Filament\Pages\WelcomeSettings;
use App\Filament\Resources\DiscordChannels\Pages\CreateDiscordChannel;
use App\Filament\Resources\DiscordChannels\Pages\EditDiscordChannel;
use App\Filament\Resources\DiscordChannels\Pages\ListDiscordChannels;
use App\Models\ChannelAccessRule;
use App\Models\DiscordChannel;
use App\Models\DiscordRole;
use App\Models\DiscordServer;
use App\Models\LevelRoleMapping;
use App\Models\Partner;
use App\Models\PartnerLevel;
use App\Models\Role;
use App\Models\TicketCategory;
use App\Models\User;
use App\Services\Discord\DiscordSyncService;
use Database\Seeders\PartnerLevelSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class PartnerAndChannelSyncTest extends TestCase
{
    use RefreshDatabase;

    private string $secret = 'test-sync-secret';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RbacSeeder::class, PartnerLevelSeeder::class]);
        config()->set('discord.internal_api.secret', $this->secret);
        config()->set('discord.bot.control_url', 'http://127.0.0.1:3100');
    }

    public function test_structure_sync_upserts_guild_channels_and_roles_and_marks_missing_inactive(): void
    {
        $payload = [
            'full_sync' => true,
            'guild' => [
                'guild_id' => '1575351957583831103',
                'name' => 'Vantage Partners',
                'member_count' => 10,
            ],
            'channels' => [
                ['channel_id' => '1001', 'name' => 'announcements', 'channel_type' => 'announcement', 'position' => 1],
                ['channel_id' => '1002', 'name' => 'vip-lounge', 'channel_type' => 'text', 'position' => 2],
            ],
            'roles' => [
                ['role_id' => '2001', 'name' => 'Gold', 'color' => 16766720, 'position' => 10, 'is_managed' => false],
                ['role_id' => '2002', 'name' => 'VIP', 'color' => 16711680, 'position' => 20, 'is_managed' => false],
            ],
        ];

        $this->postSigned('/api/internal/discord/structure-sync', $payload)
            ->assertOk()
            ->assertJson([
                'acknowledged' => true,
                'channels_count' => 2,
                'roles_count' => 2,
            ]);

        $payload['channels'] = [
            ['channel_id' => '1001', 'name' => 'announcements', 'channel_type' => 'announcement', 'position' => 1],
        ];

        $this->postSigned('/api/internal/discord/structure-sync', $payload)
            ->assertOk()
            ->assertJson(['channels_count' => 1]);

        $this->assertDatabaseHas('discord_channels', ['channel_id' => '1002', 'is_active' => false]);
    }

    public function test_member_sync_infers_level_and_detects_role_drift(): void
    {
        $server = DiscordServer::query()->create(['guild_id' => '1575351957583831103', 'name' => 'Vantage']);
        $goldRole = DiscordRole::query()->create(['server_id' => $server->getKey(), 'role_id' => '2001', 'name' => 'Gold']);
        $vipRole = DiscordRole::query()->create(['server_id' => $server->getKey(), 'role_id' => '2002', 'name' => 'VIP']);
        $goldLevel = PartnerLevel::query()->where('code', 'gold')->firstOrFail();
        $vipLevel = PartnerLevel::query()->where('code', 'vip')->firstOrFail();

        LevelRoleMapping::query()->create([
            'server_id' => $server->getKey(),
            'partner_level_id' => $goldLevel->getKey(),
            'discord_role_id' => $goldRole->getKey(),
            'is_primary' => true,
        ]);
        LevelRoleMapping::query()->create([
            'server_id' => $server->getKey(),
            'partner_level_id' => $vipLevel->getKey(),
            'discord_role_id' => $vipRole->getKey(),
            'is_primary' => true,
        ]);

        $this->postSigned('/api/internal/discord/member-sync', [
            'guild_id' => '1575351957583831103',
            'event_type' => 'full_sync',
            'members' => [
                [
                    'discord_user_id' => '9001',
                    'username' => 'alice',
                    'nickname' => 'Alice IB',
                    'role_ids' => ['2001'],
                ],
            ],
        ])->assertOk()->assertJson(['synced' => 1, 'drift' => 0]);

        $partner = Partner::query()->where('discord_user_id', '9001')->firstOrFail();
        $this->assertSame($goldLevel->getKey(), $partner->partner_level_id);
        $this->assertSame('synced', $partner->sync_status);

        $partner->update(['partner_level_id' => $vipLevel->getKey()]);

        $this->postSigned('/api/internal/discord/member-sync', [
            'guild_id' => '1575351957583831103',
            'event_type' => 'member_update',
            'members' => [
                [
                    'discord_user_id' => '9001',
                    'username' => 'alice',
                    'role_ids' => ['2001'],
                ],
            ],
        ])->assertOk()->assertJson(['synced' => 1, 'drift' => 1]);

        $this->assertSame('drift', $partner->fresh()->sync_status);

        $this->postSigned('/api/internal/discord/member-sync', [
            'guild_id' => '1575351957583831103',
            'event_type' => 'member_remove',
            'members' => [
                ['discord_user_id' => '9001'],
            ],
        ])->assertOk()->assertJson(['removed' => 1]);

        $this->assertSame(MemberStatus::Left, $partner->fresh()->member_status);
    }

    public function test_sync_partner_roles_pushes_role_changes_and_handles_failures(): void
    {
        $server = DiscordServer::query()->create(['guild_id' => '1575351957583831103', 'name' => 'Vantage']);
        $goldRole = DiscordRole::query()->create(['server_id' => $server->getKey(), 'role_id' => '2001', 'name' => 'Gold']);
        $vipRole = DiscordRole::query()->create(['server_id' => $server->getKey(), 'role_id' => '2002', 'name' => 'VIP']);
        $goldLevel = PartnerLevel::query()->where('code', 'gold')->firstOrFail();
        $vipLevel = PartnerLevel::query()->where('code', 'vip')->firstOrFail();

        LevelRoleMapping::query()->create([
            'server_id' => $server->getKey(),
            'partner_level_id' => $goldLevel->getKey(),
            'discord_role_id' => $goldRole->getKey(),
            'is_primary' => true,
        ]);
        LevelRoleMapping::query()->create([
            'server_id' => $server->getKey(),
            'partner_level_id' => $vipLevel->getKey(),
            'discord_role_id' => $vipRole->getKey(),
            'is_primary' => true,
        ]);

        $partner = Partner::query()->create([
            'server_id' => $server->getKey(),
            'discord_user_id' => '9001',
            'username' => 'alice',
            'partner_level_id' => $vipLevel->getKey(),
            'sync_status' => 'pending',
        ]);

        Http::fake([
            'http://127.0.0.1:3100/actions/sync-member-roles' => Http::sequence()
                ->push([
                    'discord_user_id' => '9001',
                    'role_ids' => ['2002'],
                ], 200)
                ->push(['message' => 'Missing Permissions'], 500),
        ]);

        app(DiscordSyncService::class)->syncPartnerRoles($partner);

        Http::assertSent(function ($request) {
            return $request->url() === 'http://127.0.0.1:3100/actions/sync-member-roles'
                && $request['add_role_ids'] === ['2002']
                && $request['remove_role_ids'] === ['2001'];
        });

        $this->assertSame('synced', $partner->fresh()->sync_status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'partner.roles_synced']);

        $threw = false;
        try {
            app(DiscordSyncService::class)->syncPartnerRoles($partner->fresh());
        } catch (RuntimeException) {
            $threw = true;
        }

        $this->assertTrue($threw, 'Expected RuntimeException when Bot control endpoint fails.');
        $this->assertSame('failed', $partner->fresh()->sync_status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'partner.roles_sync_failed', 'result' => 'failure']);
    }

    public function test_sync_channel_permissions_pushes_overwrites_for_tier_rules(): void
    {
        $server = DiscordServer::query()->create(['guild_id' => '1575351957583831103', 'name' => 'Vantage']);
        $channel = DiscordChannel::query()->create([
            'server_id' => $server->getKey(),
            'channel_id' => '1002',
            'name' => 'vip-lounge',
            'channel_type' => 'text',
        ]);
        $bronzeRole = DiscordRole::query()->create(['server_id' => $server->getKey(), 'role_id' => '2000', 'name' => 'Bronze']);
        $vipRole = DiscordRole::query()->create(['server_id' => $server->getKey(), 'role_id' => '2002', 'name' => 'VIP']);

        $bronzeLevel = PartnerLevel::query()->where('code', 'bronze')->firstOrFail();
        $vipLevel = PartnerLevel::query()->where('code', 'vip')->firstOrFail();

        LevelRoleMapping::query()->create(['server_id' => $server->getKey(), 'partner_level_id' => $bronzeLevel->getKey(), 'discord_role_id' => $bronzeRole->getKey()]);
        LevelRoleMapping::query()->create(['server_id' => $server->getKey(), 'partner_level_id' => $vipLevel->getKey(), 'discord_role_id' => $vipRole->getKey()]);

        ChannelAccessRule::query()->create([
            'discord_channel_id' => $channel->getKey(),
            'partner_level_id' => $bronzeLevel->getKey(),
            'access_mode' => ChannelAccessMode::None,
        ]);
        ChannelAccessRule::query()->create([
            'discord_channel_id' => $channel->getKey(),
            'partner_level_id' => $vipLevel->getKey(),
            'access_mode' => ChannelAccessMode::ReadWrite,
        ]);

        Http::fake([
            'http://127.0.0.1:3100/actions/sync-channel-permissions' => Http::response(['channel_id' => '1002', 'applied' => 2], 200),
        ]);

        app(DiscordSyncService::class)->syncChannelPermissions($channel);

        Http::assertSent(function ($request) {
            return $request->url() === 'http://127.0.0.1:3100/actions/sync-channel-permissions'
                && count($request['overwrites']) === 2;
        });

        $this->assertDatabaseHas('channel_access_rules', [
            'discord_channel_id' => $channel->getKey(),
            'partner_level_id' => $bronzeLevel->getKey(),
            'sync_status' => 'synced',
        ]);
    }

    public function test_filament_partner_and_channel_routes_enforce_permissions(): void
    {
        $admin = $this->createUserWithRole(StaffRole::Admin);
        $marketing = $this->createUserWithRole(StaffRole::Marketing);

        $this->actingAs($admin)->get('/admin/partners')->assertOk();
        $this->actingAs($admin)->get('/admin/partner-levels')->assertOk();
        $this->actingAs($admin)->get('/admin/discord-channels')->assertOk();
        $this->actingAs($admin)->get('/admin/discord-roles')->assertOk();

        $this->actingAs($marketing)->get('/admin/discord-channels')->assertOk();
        $this->actingAs($marketing)->get('/admin/partners')->assertForbidden();
    }

    public function test_welcome_message_configuration_and_member_add_delivery(): void
    {
        $server = DiscordServer::query()->create([
            'guild_id' => '1576899046084321351',
            'name' => '本地测试',
            'is_active' => true,
        ]);

        $channel = DiscordChannel::query()->create([
            'server_id' => $server->getKey(),
            'channel_id' => '1576899047753646202',
            'name' => '常规',
            'channel_type' => 'text',
            'is_active' => true,
        ]);

        $admin = $this->createUserWithRole(StaffRole::Admin);

        $this->actingAs($admin)->get('/admin/welcome-settings')->assertOk();

        Livewire::actingAs($admin)
            ->test(WelcomeSettings::class)
            ->fillForm([
                'welcome_enabled' => true,
                'welcome_channel_id' => $channel->channel_id,
                'welcome_message' => '欢迎 {user}（{username}）来到 {server}！',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('discord_servers', [
            'id' => $server->getKey(),
            'welcome_enabled' => true,
            'welcome_channel_id' => $channel->channel_id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'discord.welcome_config_updated',
            'resource_id' => (string) $server->getKey(),
        ]);

        $this->postSigned('/api/internal/discord/member-sync', [
            'guild_id' => $server->guild_id,
            'guild_name' => $server->name,
            'event_type' => 'member_add',
            'members' => [
                [
                    'discord_user_id' => '99001122',
                    'username' => 'new_partner',
                    'role_ids' => [],
                ],
            ],
        ])->assertOk()
            ->assertJson([
                'acknowledged' => true,
                'welcome_delivery' => [
                    'mode' => 'channel',
                    'discord_user_id' => '99001122',
                    'channel_id' => $channel->channel_id,
                    'content' => '欢迎 <@99001122>（new_partner）来到 本地测试！',
                ],
            ]);

        $bronzeRole = DiscordRole::query()->create([
            'server_id' => $server->getKey(),
            'role_id' => '1576899047753649999',
            'name' => 'Bronze',
            'is_managed' => false,
            'is_active' => true,
        ]);

        Livewire::actingAs($admin)
            ->test(WelcomeSettings::class)
            ->fillForm([
                'welcome_enabled' => true,
                'welcome_delivery_mode' => 'dm',
                'default_join_role_id' => $bronzeRole->role_id,
                'welcome_message' => '私信欢迎 {user} 加入 {server}！',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('discord_servers', [
            'id' => $server->getKey(),
            'welcome_delivery_mode' => 'dm',
            'welcome_channel_id' => null,
            'default_join_role_id' => $bronzeRole->role_id,
        ]);

        $this->postSigned('/api/internal/discord/member-sync', [
            'guild_id' => $server->guild_id,
            'guild_name' => $server->name,
            'event_type' => 'member_add',
            'members' => [
                [
                    'discord_user_id' => '99001133',
                    'username' => 'dm_partner',
                    'role_ids' => [],
                ],
            ],
        ])->assertOk()
            ->assertJson([
                'acknowledged' => true,
                'assign_role_id' => $bronzeRole->role_id,
                'welcome_delivery' => [
                    'mode' => 'dm',
                    'discord_user_id' => '99001133',
                    'channel_id' => null,
                    'content' => '私信欢迎 <@99001133> 加入 本地测试！',
                ],
            ]);

        $this->postSigned('/api/internal/discord/member-sync', [
            'guild_id' => $server->guild_id,
            'guild_name' => $server->name,
            'event_type' => 'member_update',
            'members' => [
                [
                    'discord_user_id' => '99001122',
                    'username' => 'new_partner',
                    'role_ids' => [],
                ],
            ],
        ])->assertOk()
            ->assertJson([
                'acknowledged' => true,
                'welcome_delivery' => null,
            ]);
    }

    public function test_admin_can_create_update_delete_and_prune_discord_channels_synced_with_bot(): void
    {
        $server = DiscordServer::query()->create([
            'guild_id' => '1576899046084321351',
            'name' => '本地测试',
            'is_active' => true,
        ]);

        $staleChannel = DiscordChannel::query()->create([
            'server_id' => $server->getKey(),
            'channel_id' => '999000111222',
            'name' => 'old-deleted-channel',
            'channel_type' => 'text',
            'is_active' => false,
        ]);

        $admin = $this->createUserWithRole(StaffRole::Admin);
        $marketing = $this->createUserWithRole(StaffRole::Marketing);

        $this->actingAs($marketing)->get('/admin/discord-channels/create')->assertForbidden();
        $this->actingAs($admin)->get('/admin/discord-channels/create')->assertOk();

        Http::fake([
            'http://127.0.0.1:3100/actions/create-channel' => Http::response([
                'channel_id' => '888777666555',
                'parent_id' => null,
                'name' => 'partner-announcements',
                'channel_type' => 'text',
                'topic' => '重要通知频道',
                'position' => 5,
            ], 201),
            'http://127.0.0.1:3100/actions/update-channel' => Http::response([
                'channel_id' => '888777666555',
                'parent_id' => null,
                'name' => 'partner-updates',
                'channel_type' => 'text',
                'topic' => '更新后的简介',
                'position' => 5,
            ], 200),
            'http://127.0.0.1:3100/actions/delete-channel' => Http::response([
                'deleted' => true,
                'channel_id' => '888777666555',
            ], 200),
        ]);

        Livewire::actingAs($admin)
            ->test(CreateDiscordChannel::class)
            ->fillForm([
                'name' => 'partner-announcements',
                'channel_type' => 'text',
                'topic' => '重要通知频道',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $created = DiscordChannel::query()->where('channel_id', '888777666555')->firstOrFail();
        $this->assertSame('partner-announcements', $created->name);
        $this->assertDatabaseHas('audit_logs', ['action' => 'channel.created']);

        Livewire::actingAs($admin)
            ->test(EditDiscordChannel::class, ['record' => $created->getKey()])
            ->fillForm([
                'name' => 'partner-updates',
                'topic' => '更新后的简介',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('partner-updates', $created->fresh()->name);
        $this->assertDatabaseHas('audit_logs', ['action' => 'channel.updated']);

        Livewire::actingAs($admin)
            ->test(ListDiscordChannels::class)
            ->callAction('pruneInactive')
            ->callTableAction('delete', $created);

        $this->assertDatabaseMissing('discord_channels', ['id' => $staleChannel->getKey()]);
        $this->assertDatabaseMissing('discord_channels', ['id' => $created->getKey()]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'channel.deleted']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'channel.pruned_inactive']);
    }

    public function test_sync_channel_permissions_auto_provisions_missing_tier_roles_syncs_partners_and_restricts_everyone(): void
    {
        $server = DiscordServer::query()->create([
            'guild_id' => '1576899046084321351',
            'name' => '本地测试',
            'is_active' => true,
        ]);

        $goldLevel = PartnerLevel::query()->where('code', 'gold')->firstOrFail();

        $channel = DiscordChannel::query()->create([
            'server_id' => $server->getKey(),
            'channel_id' => '1577167170708971570',
            'name' => 'vip专用',
            'channel_type' => 'text',
            'is_active' => true,
        ]);

        $partner = Partner::query()->create([
            'server_id' => $server->getKey(),
            'discord_user_id' => '1576796042559758466',
            'username' => 'shubing0699',
            'partner_level_id' => $goldLevel->getKey(),
            'member_status' => MemberStatus::Active,
            'sync_status' => 'pending',
        ]);

        ChannelAccessRule::query()->create([
            'discord_channel_id' => $channel->getKey(),
            'partner_level_id' => $goldLevel->getKey(),
            'access_mode' => ChannelAccessMode::Read,
            'sync_status' => 'pending',
        ]);

        Http::fake([
            'http://127.0.0.1:3100/actions/ensure-role' => Http::response([
                'role_id' => '888111000111',
                'name' => $goldLevel->name,
                'color' => 0,
                'position' => 2,
                'is_managed' => false,
                'created' => true,
            ], 201),
            'http://127.0.0.1:3100/actions/sync-member-roles' => Http::response([
                'discord_user_id' => '1576796042559758466',
                'role_ids' => ['888111000111'],
            ], 200),
            'http://127.0.0.1:3100/actions/sync-channel-permissions' => Http::response([
                'channel_id' => '1577167170708971570',
                'applied' => 1,
                'restricted_everyone' => true,
            ], 200),
        ]);

        app(DiscordSyncService::class)->syncChannelPermissions($channel);

        Http::assertSent(fn ($request) => $request->url() === 'http://127.0.0.1:3100/actions/ensure-role'
            && $request['name'] === $goldLevel->name);

        Http::assertSent(fn ($request) => $request->url() === 'http://127.0.0.1:3100/actions/sync-member-roles'
            && $request['discord_user_id'] === '1576796042559758466'
            && $request['add_role_ids'] === ['888111000111']);

        Http::assertSent(fn ($request) => $request->url() === 'http://127.0.0.1:3100/actions/sync-channel-permissions'
            && $request['channel_id'] === '1577167170708971570'
            && $request['restrict_everyone'] === true
            && $request['overwrites'] === [[
                'role_id' => '888111000111',
                'access_mode' => 'read',
            ]]);

        $this->assertDatabaseHas('discord_roles', [
            'server_id' => $server->getKey(),
            'role_id' => '888111000111',
            'name' => $goldLevel->name,
        ]);
        $this->assertDatabaseHas('level_role_mappings', [
            'server_id' => $server->getKey(),
            'partner_level_id' => $goldLevel->getKey(),
            'is_primary' => true,
        ]);
        $this->assertSame('synced', $partner->fresh()->sync_status);

        ChannelAccessRule::query()->where('discord_channel_id', $channel->getKey())->delete();
        app(DiscordSyncService::class)->syncChannelPermissions($channel);

        Http::assertSent(fn ($request) => $request->url() === 'http://127.0.0.1:3100/actions/sync-channel-permissions'
            && $request['channel_id'] === '1577167170708971570'
            && $request['overwrites'] === []
            && $request['managed_role_ids'] === ['888111000111']);
    }

    public function test_admin_can_create_update_and_delete_discord_roles_synced_with_bot(): void
    {
        $server = DiscordServer::query()->create([
            'guild_id' => '1576899046084321351',
            'name' => '本地测试',
            'is_active' => true,
        ]);

        $admin = $this->createUserWithRole(StaffRole::Admin);

        Http::fake([
            'http://127.0.0.1:3100/actions/create-role' => Http::response([
                'role_id' => '1588000000000000001',
                'name' => 'Platinum',
                'color' => 0xFFAA00,
                'position' => 5,
                'is_managed' => false,
            ], 201),
            'http://127.0.0.1:3100/actions/update-role' => Http::response([
                'role_id' => '1588000000000000001',
                'name' => 'Platinum Pro',
                'color' => 0x00AAFF,
                'position' => 5,
                'is_managed' => false,
            ], 200),
            'http://127.0.0.1:3100/actions/delete-role' => Http::response([
                'deleted' => true,
                'role_id' => '1588000000000000001',
            ], 200),
        ]);

        $syncService = app(DiscordSyncService::class);
        $created = $syncService->createDiscordRole([
            'name' => 'Platinum',
            'color' => '#FFAA00',
        ], $admin);

        $this->assertSame('1588000000000000001', $created->role_id);
        $this->assertSame('Platinum', $created->name);
        $this->assertSame(0xFFAA00, $created->color);

        $updated = $syncService->updateDiscordRole($created, [
            'name' => 'Platinum Pro',
            'color' => '#00AAFF',
        ], $admin);

        $this->assertSame('Platinum Pro', $updated->name);
        $this->assertSame(0x00AAFF, $updated->color);

        $syncService->deleteDiscordRole($updated, $admin);

        $this->assertDatabaseMissing('discord_roles', ['role_id' => '1588000000000000001']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'role.created']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'role.updated']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'role.deleted']);
    }

    public function test_admin_can_kick_partner_from_discord_server(): void
    {
        $server = DiscordServer::query()->create([
            'guild_id' => '1576899046084321351',
            'name' => '本地测试',
            'is_active' => true,
        ]);

        $partner = Partner::query()->create([
            'server_id' => $server->getKey(),
            'discord_user_id' => '1576796042559758466',
            'username' => 'kick_target',
            'member_status' => MemberStatus::Active,
            'discord_role_ids' => ['1577209200948543498'],
            'sync_status' => 'synced',
        ]);

        $admin = $this->createUserWithRole(StaffRole::Admin);

        Http::fake([
            'http://127.0.0.1:3100/actions/kick-member' => Http::response([
                'kicked' => true,
                'discord_user_id' => '1576796042559758466',
            ], 200),
        ]);

        app(DiscordSyncService::class)->kickPartner($partner, $admin, '违反社群规范');

        Http::assertSent(fn ($request) => $request->url() === 'http://127.0.0.1:3100/actions/kick-member'
            && $request['guild_id'] === '1576899046084321351'
            && $request['discord_user_id'] === '1576796042559758466'
            && $request['reason'] === '违反社群规范');

        $fresh = $partner->fresh();
        $this->assertSame(MemberStatus::Left, $fresh->member_status);
        $this->assertSame([], $fresh->discord_role_ids);
        $this->assertNotNull($fresh->synced_at);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'partner.kicked',
            'resource_id' => (string) $partner->getKey(),
        ]);
    }

    public function test_switch_server_deletes_old_server_data_and_pulls_new_server_without_pushing(): void
    {
        $oldServer = DiscordServer::query()->create([
            'guild_id' => '111111111111111111',
            'name' => '旧服务器',
            'is_active' => true,
        ]);

        DiscordChannel::query()->create([
            'server_id' => $oldServer->getKey(),
            'channel_id' => '111000000000000001',
            'name' => 'old-general',
            'channel_type' => 'text',
            'position' => 1,
            'is_active' => true,
        ]);

        DiscordRole::query()->create([
            'server_id' => $oldServer->getKey(),
            'role_id' => '111000000000000002',
            'name' => 'Old VIP',
            'color' => 0,
            'position' => 1,
            'is_managed' => false,
            'is_active' => true,
        ]);

        Partner::query()->create([
            'server_id' => $oldServer->getKey(),
            'discord_user_id' => '111000000000000003',
            'username' => 'old_member',
            'member_status' => MemberStatus::Active,
            'sync_status' => 'synced',
        ]);

        $category = TicketCategory::query()->create([
            'name' => 'General Support',
            'code' => 'general_support',
            'default_channel_id' => '111000000000000001',
            'is_active' => true,
        ]);

        $admin = $this->createUserWithRole(StaffRole::Admin);

        Http::fake([
            'http://127.0.0.1:3100/actions/sync-now' => Http::response([
                'guild_id' => '222222222222222222',
                'guild_name' => '新服务器',
                'structure' => [
                    'full_sync' => true,
                    'guild' => [
                        'guild_id' => '222222222222222222',
                        'name' => '新服务器',
                        'member_count' => 1,
                    ],
                    'channels' => [
                        [
                            'channel_id' => '222000000000000001',
                            'name' => 'new-general',
                            'channel_type' => 'text',
                            'position' => 1,
                        ],
                    ],
                    'roles' => [
                        [
                            'role_id' => '222000000000000002',
                            'name' => 'New VIP',
                            'color' => 0,
                            'position' => 2,
                            'is_managed' => false,
                        ],
                    ],
                ],
                'members' => [
                    [
                        'discord_user_id' => '222000000000000003',
                        'username' => 'new_member',
                        'role_ids' => ['222000000000000002'],
                    ],
                ],
            ], 200),
        ]);

        $summary = app(DiscordSyncService::class)->switchServer('222222222222222222', $admin);

        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request->url() === 'http://127.0.0.1:3100/actions/sync-now'
            && $request['guild_id'] === '222222222222222222'
            && $request['return_snapshot'] === true
            && $request['include_members'] === true);

        $this->assertSame(1, $summary['removed_servers']);
        $this->assertSame(1, $summary['channels_synced']);
        $this->assertSame(1, $summary['roles_synced']);
        $this->assertSame(1, $summary['members_synced']);

        $this->assertDatabaseMissing('discord_servers', ['guild_id' => '111111111111111111']);
        $this->assertDatabaseMissing('discord_channels', ['channel_id' => '111000000000000001']);
        $this->assertDatabaseMissing('discord_roles', ['role_id' => '111000000000000002']);
        $this->assertDatabaseMissing('partners', ['discord_user_id' => '111000000000000003']);

        $this->assertDatabaseHas('discord_servers', ['guild_id' => '222222222222222222', 'name' => '新服务器']);
        $this->assertDatabaseHas('discord_channels', ['channel_id' => '222000000000000001', 'name' => 'new-general']);
        $this->assertDatabaseHas('discord_roles', ['role_id' => '222000000000000002', 'name' => 'New VIP']);
        $this->assertDatabaseHas('partners', ['discord_user_id' => '222000000000000003', 'username' => 'new_member']);

        $this->assertNull($category->fresh()->default_channel_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'discord.server_switched']);
    }

    public function test_switch_server_keeps_old_data_when_snapshot_fetch_fails(): void
    {
        $oldServer = DiscordServer::query()->create([
            'guild_id' => '111111111111111111',
            'name' => '旧服务器',
            'is_active' => true,
        ]);

        DiscordChannel::query()->create([
            'server_id' => $oldServer->getKey(),
            'channel_id' => '111000000000000001',
            'name' => 'old-general',
            'channel_type' => 'text',
            'position' => 1,
            'is_active' => true,
        ]);

        Http::fake([
            'http://127.0.0.1:3100/actions/sync-now' => Http::response(['message' => 'Unknown Guild'], 500),
        ]);

        try {
            app(DiscordSyncService::class)->switchServer('999999999999999999');
            $this->fail('Expected RuntimeException when snapshot fetch fails.');
        } catch (RuntimeException) {
            // Expected.
        }

        $this->assertDatabaseHas('discord_servers', ['guild_id' => '111111111111111111']);
        $this->assertDatabaseHas('discord_channels', ['channel_id' => '111000000000000001']);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function postSigned(string $uri, array $payload): TestResponse
    {
        $rawBody = json_encode($payload, JSON_THROW_ON_ERROR);
        $timestamp = (string) time();
        $nonce = (string) Str::uuid();
        $signature = hash_hmac('sha256', "{$timestamp}.{$nonce}.{$rawBody}", $this->secret);

        return $this->postJson($uri, $payload, [
            'X-Bot-Timestamp' => $timestamp,
            'X-Bot-Nonce' => $nonce,
            'X-Bot-Signature' => $signature,
        ]);
    }

    private function createUserWithRole(StaffRole $staffRole): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');
        $role = Role::query()->where('slug', $staffRole->value)->firstOrFail();
        $user->roles()->attach($role->getKey());

        return $user->fresh('roles');
    }
}
