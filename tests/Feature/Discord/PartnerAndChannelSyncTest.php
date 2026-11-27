<?php

namespace Tests\Feature\Discord;

use App\Enums\ChannelAccessMode;
use App\Enums\MemberStatus;
use App\Enums\StaffRole;
use App\Models\ChannelAccessRule;
use App\Models\DiscordChannel;
use App\Models\DiscordRole;
use App\Models\DiscordServer;
use App\Models\LevelRoleMapping;
use App\Models\Partner;
use App\Models\PartnerLevel;
use App\Models\Role;
use App\Models\User;
use App\Services\Discord\DiscordSyncService;
use Database\Seeders\PartnerLevelSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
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
