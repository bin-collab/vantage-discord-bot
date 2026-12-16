<?php

namespace Tests\Feature\Moderation;

use App\Enums\ModerationReviewStatus;
use App\Enums\ModerationRiskLevel;
use App\Enums\ModerationRuleType;
use App\Enums\StaffRole;
use App\Models\DiscordServer;
use App\Models\ModerationAllowlist;
use App\Models\ModerationEvent;
use App\Models\ModerationKeyword;
use App\Models\ModerationRule;
use App\Models\Role;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\User;
use App\Services\Moderation\ModerationService;
use Database\Seeders\KnowledgeAndTicketSeeder;
use Database\Seeders\ModerationSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ModerationTest extends TestCase
{
    use RefreshDatabase;

    private string $secret = 'test-moderation-secret';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RbacSeeder::class, ModerationSeeder::class]);
        config()->set('discord.internal_api.secret', $this->secret);
        config()->set('discord.bot.control_url', 'http://127.0.0.1:3100');
    }

    public function test_competitor_broker_promotion_triggers_escalation_and_compliance_alert(): void
    {
        DiscordServer::query()->create([
            'guild_id' => '1575351957583831103',
            'name' => 'Vantage Partners',
            'compliance_channel_id' => '999000111',
        ]);

        $response = $this->postSigned('/api/internal/discord/message-moderate', [
            'guild_id' => '1575351957583831103',
            'channel_id' => '1001',
            'discord_user_id' => '8001',
            'username' => 'promo_bot',
            'discord_message_id' => '555001',
            'content' => 'Join https://exness.com/register for higher rebates!',
        ]);

        $response->assertOk()
            ->assertJson([
                'flagged' => true,
                'rule_type' => 'competitor_broker',
                'risk_level' => 'high',
                'delete_message' => true,
                'timeout_seconds' => 900,
                'compliance_alert' => [
                    'channel_id' => '999000111',
                ],
            ]);

        $this->assertDatabaseHas('moderation_events', [
            'discord_user_id' => '8001',
            'risk_level' => ModerationRiskLevel::High->value,
            'review_status' => ModerationReviewStatus::Escalated->value,
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'moderation.compliance_escalated',
        ]);
    }

    public function test_scam_and_impersonation_messages_are_flagged_and_allowlist_exempts_trusted_domains(): void
    {
        $this->postSigned('/api/internal/discord/message-moderate', [
            'guild_id' => '1575351957583831103',
            'channel_id' => '1001',
            'discord_user_id' => '8002',
            'username' => 'fake_staff',
            'content' => 'DM me for official support now',
        ])->assertOk()->assertJson([
            'flagged' => true,
            'rule_type' => 'impersonation',
        ]);

        $this->postSigned('/api/internal/discord/message-moderate', [
            'guild_id' => '1575351957583831103',
            'channel_id' => '1001',
            'discord_user_id' => '8003',
            'username' => 'normal_partner',
            'content' => 'Check official portal https://www.vantagemarkets.com/partners',
        ])->assertOk()->assertJson([
            'flagged' => false,
        ]);

        ModerationAllowlist::query()->create([
            'allow_type' => 'discord_user',
            'value' => '8004',
            'is_enabled' => true,
        ]);

        $this->postSigned('/api/internal/discord/message-moderate', [
            'guild_id' => '1575351957583831103',
            'channel_id' => '1001',
            'discord_user_id' => '8004',
            'username' => 'compliance_tester',
            'content' => 'Testing exness.com rule safely',
        ])->assertOk()->assertJson([
            'flagged' => false,
        ]);
    }

    public function test_spam_flood_triggers_on_rapid_messages(): void
    {
        for ($i = 1; $i <= 4; $i++) {
            $this->postSigned('/api/internal/discord/message-moderate', [
                'guild_id' => '1575351957583831103',
                'channel_id' => '1001',
                'discord_user_id' => '8005',
                'username' => 'spammer',
                'content' => "Message #{$i}",
            ])->assertOk()->assertJson(['flagged' => false]);
        }

        $this->postSigned('/api/internal/discord/message-moderate', [
            'guild_id' => '1575351957583831103',
            'channel_id' => '1001',
            'discord_user_id' => '8005',
            'username' => 'spammer',
            'content' => 'Message #5',
        ])->assertOk()->assertJson([
            'flagged' => true,
            'rule_type' => 'spam_flood',
        ]);
    }

    public function test_spam_flood_uses_fixed_window_so_slow_spaced_messages_do_not_falsely_accumulate(): void
    {
        $baseTime = now()->utc()->startOfMinute();

        for ($i = 0; $i < 6; $i++) {
            $this->travelTo($baseTime->copy()->addSeconds($i * 15));

            $this->postSigned('/api/internal/discord/message-moderate', [
                'guild_id' => '1575351957583831103',
                'channel_id' => '1001',
                'discord_user_id' => '8010',
                'username' => 'steady_partner',
                'content' => "Steady check-in #{$i}",
            ])->assertOk()->assertJson(['flagged' => false]);
        }

        $this->travelBack();
    }

    public function test_moderation_cache_invalidates_on_model_update_and_skips_flagging_inside_ticket_threads(): void
    {
        $this->seed([KnowledgeAndTicketSeeder::class]);

        $this->postSigned('/api/internal/discord/message-moderate', [
            'guild_id' => '1575351957583831103',
            'channel_id' => '1001',
            'discord_user_id' => '8011',
            'username' => 'partner_cache',
            'content' => 'hello world',
        ])->assertOk()->assertJson(['flagged' => false]);

        ModerationKeyword::query()->create([
            'category' => 'scam_phishing',
            'keyword' => 'banned_secret_phrase',
            'match_type' => 'contains',
            'is_enabled' => true,
        ]);

        $this->postSigned('/api/internal/discord/message-moderate', [
            'guild_id' => '1575351957583831103',
            'channel_id' => '1001',
            'discord_user_id' => '8011',
            'username' => 'partner_cache',
            'content' => 'Testing banned_secret_phrase detection',
        ])->assertOk()->assertJson(['flagged' => true]);

        $server = DiscordServer::query()->where('guild_id', '1575351957583831103')->firstOrFail();
        $category = TicketCategory::query()->firstOrFail();
        Ticket::query()->create([
            'ticket_number' => 'PCMS-202611-7777',
            'server_id' => $server->getKey(),
            'category_id' => $category->getKey(),
            'discord_user_id' => '8011',
            'discord_thread_id' => 'thread-ticket-7777',
            'subject' => '申诉说明',
            'description' => '引用被拦截内容说明原因',
        ]);

        $this->postSigned('/api/internal/discord/message-moderate', [
            'guild_id' => '1575351957583831103',
            'channel_id' => 'thread-ticket-7777',
            'discord_user_id' => '8011',
            'username' => 'partner_cache',
            'is_thread' => true,
            'content' => '申诉引用 banned_secret_phrase 与 https://exness.com',
        ])->assertOk()->assertJson(['flagged' => false]);

        $this->assertDatabaseHas('activity_events', [
            'channel_id' => 'thread-ticket-7777',
            'discord_user_id' => '8011',
        ]);

        $this->postSigned('/api/internal/discord/message-moderate', [
            'guild_id' => '1575351957583831103',
            'channel_id' => 'ordinary-thread-999',
            'discord_user_id' => '8011',
            'username' => 'partner_cache',
            'is_thread' => true,
            'content' => 'Ordinary thread still moderated: banned_secret_phrase',
        ])->assertOk()->assertJson(['flagged' => true]);
    }

    public function test_review_event_marks_false_positive_and_lifts_discord_timeout(): void
    {
        $server = DiscordServer::query()->create([
            'guild_id' => '1575351957583831103',
            'name' => 'Vantage Partners',
        ]);

        $event = ModerationEvent::query()->create([
            'server_id' => $server->getKey(),
            'channel_id' => '1001',
            'discord_user_id' => '8006',
            'username' => 'partner_one',
            'matched_content' => 'Some flagged message',
            'risk_level' => ModerationRiskLevel::High,
            'action_taken' => 'delete_message, timeout_15m',
            'review_status' => ModerationReviewStatus::Escalated,
        ]);

        $compliance = $this->createUserWithRole(StaffRole::Compliance);

        Http::fake([
            'http://127.0.0.1:3100/actions/remove-timeout' => Http::response(['timeout_removed' => true], 200),
        ]);

        app(ModerationService::class)->reviewEvent(
            event: $event,
            status: ModerationReviewStatus::FalsePositive,
            notes: 'False alarm after manual verification',
            reviewer: $compliance,
            liftTimeout: true,
        );

        Http::assertSent(fn ($request) => $request->url() === 'http://127.0.0.1:3100/actions/remove-timeout'
            && $request['discord_user_id'] === '8006');

        $fresh = $event->fresh();
        $this->assertSame(ModerationReviewStatus::FalsePositive, $fresh->review_status);
        $this->assertSame($compliance->getKey(), $fresh->reviewed_by);
        $this->assertDatabaseHas('audit_logs', ['action' => 'moderation.event_reviewed']);
    }

    public function test_moderation_filament_routes_enforce_role_permissions(): void
    {
        $moderator = $this->createUserWithRole(StaffRole::Moderator);
        $compliance = $this->createUserWithRole(StaffRole::Compliance);
        $marketing = $this->createUserWithRole(StaffRole::Marketing);

        $this->actingAs($moderator)->get('/admin/moderation-rules')->assertOk();
        $this->actingAs($moderator)->get('/admin/moderation-rule-types')->assertOk();
        $this->actingAs($moderator)->get('/admin/moderation-allowlists')->assertOk();
        $this->actingAs($moderator)->get('/admin/moderation-events')->assertOk();

        $this->actingAs($compliance)->get('/admin/moderation-events')->assertOk();

        $this->actingAs($marketing)->get('/admin/moderation-events')->assertForbidden();
        $this->actingAs($marketing)->get('/admin/moderation-rules')->assertForbidden();
        $this->actingAs($marketing)->get('/admin/moderation-rule-types')->assertForbidden();
    }

    public function test_moderation_rule_with_kick_user_returns_kick_action(): void
    {
        DiscordServer::query()->create([
            'guild_id' => '1575351957583831103',
            'name' => 'Vantage Partners',
            'compliance_channel_id' => '999000111',
        ]);

        $rule = ModerationRule::query()->create([
            'name' => '严重违规立即踢出',
            'rule_type' => ModerationRuleType::ScamPhishing->value,
            'risk_level' => ModerationRiskLevel::Critical,
            'priority' => 1,
            'actions_json' => [
                'delete_message' => true,
                'warn_user' => true,
                'timeout_minutes' => 60,
                'kick_user' => true,
                'notify_compliance' => true,
            ],
            'is_enabled' => true,
        ]);

        ModerationKeyword::query()->create([
            'rule_id' => $rule->getKey(),
            'category' => ModerationRuleType::ScamPhishing->value,
            'keyword' => '私聊发助记词',
            'match_type' => 'contains',
            'is_enabled' => true,
        ]);

        $response = $this->postSigned('/api/internal/discord/message-moderate', [
            'guild_id' => '1575351957583831103',
            'channel_id' => '1001',
            'discord_user_id' => '8099',
            'username' => 'scammer_kick',
            'discord_message_id' => '555099',
            'content' => '请私聊发助记词给我',
            'role_ids' => [],
        ]);

        $response->assertOk()
            ->assertJsonPath('flagged', true)
            ->assertJsonPath('delete_message', true)
            ->assertJsonPath('kick_user', true)
            ->assertJsonPath('timeout_seconds', 0);

        $event = ModerationEvent::query()->where('discord_user_id', '8099')->firstOrFail();
        $this->assertStringContainsString('kick_user', (string) $event->action_taken);
    }

    public function test_channel_scoped_moderation_rule_only_applies_to_selected_channels(): void
    {
        DiscordServer::query()->create([
            'guild_id' => '1575351957583831103',
            'name' => 'Vantage Partners',
        ]);

        $rule = ModerationRule::query()->create([
            'name' => '仅限公告频道拦截',
            'rule_type' => ModerationRuleType::SensitiveKeyword->value,
            'risk_level' => ModerationRiskLevel::Medium,
            'priority' => 1,
            'conditions_json' => [
                'scope_type' => 'channels',
                'channel_ids' => ['2001'],
            ],
            'actions_json' => [
                'delete_message' => true,
                'warn_user' => true,
                'timeout_minutes' => 0,
            ],
            'is_enabled' => true,
        ]);

        ModerationKeyword::query()->create([
            'rule_id' => $rule->getKey(),
            'category' => ModerationRuleType::SensitiveKeyword->value,
            'keyword' => '频道专属测试词',
            'match_type' => 'contains',
            'is_enabled' => true,
        ]);

        // Unselected channel should NOT be flagged.
        $this->postSigned('/api/internal/discord/message-moderate', [
            'guild_id' => '1575351957583831103',
            'channel_id' => '2002',
            'discord_user_id' => '8101',
            'username' => 'member_other_channel',
            'discord_message_id' => '555101',
            'content' => '这里发一下频道专属测试词',
            'role_ids' => [],
        ])->assertOk()->assertJsonPath('flagged', false);

        // Selected channel SHOULD be flagged.
        $this->postSigned('/api/internal/discord/message-moderate', [
            'guild_id' => '1575351957583831103',
            'channel_id' => '2001',
            'discord_user_id' => '8102',
            'username' => 'member_target_channel',
            'discord_message_id' => '555102',
            'content' => '这里发一下频道专属测试词',
            'role_ids' => [],
        ])->assertOk()
            ->assertJsonPath('flagged', true)
            ->assertJsonPath('rule_name', '仅限公告频道拦截');

        // Thread under selected channel SHOULD also be flagged via parent_channel_id.
        $this->postSigned('/api/internal/discord/message-moderate', [
            'guild_id' => '1575351957583831103',
            'channel_id' => '999888',
            'parent_channel_id' => '2001',
            'is_thread' => true,
            'discord_user_id' => '8103',
            'username' => 'member_target_thread',
            'discord_message_id' => '555103',
            'content' => '子线程里发频道专属测试词',
            'role_ids' => [],
        ])->assertOk()
            ->assertJsonPath('flagged', true)
            ->assertJsonPath('rule_name', '仅限公告频道拦截');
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
