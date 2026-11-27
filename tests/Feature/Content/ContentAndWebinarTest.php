<?php

namespace Tests\Feature\Content;

use App\Enums\ScheduledMessageStatus;
use App\Enums\StaffRole;
use App\Enums\WebinarStatus;
use App\Models\DiscordChannel;
use App\Models\DiscordServer;
use App\Models\Role;
use App\Models\ScheduledMessage;
use App\Models\ScheduledMessageTarget;
use App\Models\User;
use App\Models\Webinar;
use App\Services\Content\ContentDispatchService;
use App\Services\Content\WebinarService;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ContentAndWebinarTest extends TestCase
{
    use RefreshDatabase;

    private string $secret = 'test-content-secret';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        config()->set('discord.internal_api.secret', $this->secret);
        config()->set('discord.bot.control_url', 'http://127.0.0.1:3100');
    }

    public function test_due_scheduled_message_is_dispatched_with_pin_and_records_target_status(): void
    {
        $server = DiscordServer::query()->create(['guild_id' => '1575351957583831103', 'name' => 'Vantage']);
        $channel = DiscordChannel::query()->create([
            'server_id' => $server->getKey(),
            'channel_id' => '1001',
            'name' => 'announcements',
            'channel_type' => 'announcement',
        ]);

        $message = ScheduledMessage::query()->create([
            'server_id' => $server->getKey(),
            'title' => '12月合作伙伴激励政策公告',
            'content' => '最新返佣政策已发布！',
            'embed_json' => ['title' => '激励政策更新', 'description' => '详情见官网'],
            'should_pin' => true,
            'unpin_previous' => true,
            'scheduled_at' => now()->utc()->subMinute(),
            'status' => ScheduledMessageStatus::Scheduled,
        ]);

        ScheduledMessageTarget::query()->create([
            'scheduled_message_id' => $message->getKey(),
            'discord_channel_id' => $channel->getKey(),
        ]);

        Http::fake([
            'http://127.0.0.1:3100/actions/send-message' => Http::response(['discord_message_id' => '777888'], 200),
        ]);

        $count = app(ContentDispatchService::class)->dispatchDueMessages();

        $this->assertSame(1, $count);
        Http::assertSent(fn ($request) => $request->url() === 'http://127.0.0.1:3100/actions/send-message'
            && $request['pin'] === true
            && $request['unpin_previous'] === true);

        $this->assertSame(ScheduledMessageStatus::Sent, $message->fresh()->status);
        $this->assertDatabaseHas('scheduled_message_targets', [
            'scheduled_message_id' => $message->getKey(),
            'delivery_status' => 'sent',
            'discord_message_id' => '777888',
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'content.message_dispatched']);
    }

    public function test_webinar_reminders_checkin_and_recap_lifecycle(): void
    {
        $server = DiscordServer::query()->create(['guild_id' => '1575351957583831103', 'name' => 'Vantage']);
        $channel = DiscordChannel::query()->create([
            'server_id' => $server->getKey(),
            'channel_id' => '1002',
            'name' => 'webinars',
            'channel_type' => 'announcement',
        ]);

        $webinar = Webinar::query()->create([
            'server_id' => $server->getKey(),
            'announce_channel_id' => $channel->getKey(),
            'title' => '2026 Q4 伙伴增长策略研讨会',
            'speaker' => 'Alex Chen',
            'description' => '探讨高净值客户留存与合规增长',
            'meeting_url' => 'https://zoom.us/j/123456',
            'start_at' => now()->utc()->addHours(12),
            'timezone' => 'Asia/Shanghai',
            'status' => WebinarStatus::Scheduled,
        ]);

        Http::fake([
            'http://127.0.0.1:3100/actions/send-message' => Http::response(['discord_message_id' => '888111'], 200),
        ]);

        $webinarService = app(WebinarService::class);
        $this->assertSame(1, $webinarService->processDueReminders());
        $this->assertNotNull($webinar->fresh()->reminded_24h_at);

        $webinar->update(['start_at' => now()->utc()->addMinutes(30)]);
        $this->assertSame(1, $webinarService->processDueReminders());
        $this->assertNotNull($webinar->fresh()->reminded_1h_at);

        $webinar->update(['start_at' => now()->utc()->subMinutes(5)]);
        $this->assertSame(1, $webinarService->processDueReminders());
        $this->assertSame(WebinarStatus::Live, $webinar->fresh()->status);

        $this->postSigned('/api/internal/webinars/checkin', [
            'guild_id' => '1575351957583831103',
            'discord_user_id' => '6001',
        ])->assertOk()->assertJson(['acknowledged' => true]);

        $this->assertDatabaseHas('webinar_attendances', [
            'webinar_id' => $webinar->getKey(),
            'discord_user_id' => '6001',
            'attended' => true,
        ]);

        $webinar->update([
            'recording_url' => 'https://vimeo.com/123456',
            'summary' => '1. 伙伴素材合规要点；2. 季度返佣政策回顾。',
        ]);

        $marketing = $this->createUserWithRole(StaffRole::Marketing);
        $webinarService->publishRecap($webinar->fresh(), $marketing);

        $this->assertSame(WebinarStatus::Completed, $webinar->fresh()->status);
        $this->assertNotNull($webinar->fresh()->recap_published_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'webinar.recap_published']);
    }

    public function test_content_and_webinar_filament_routes_enforce_permissions(): void
    {
        $marketing = $this->createUserWithRole(StaffRole::Marketing);
        $analyst = $this->createUserWithRole(StaffRole::Analyst);

        $this->actingAs($marketing)->get('/admin/scheduled-messages')->assertOk();
        $this->actingAs($marketing)->get('/admin/message-templates')->assertOk();
        $this->actingAs($marketing)->get('/admin/webinars')->assertOk();

        $this->actingAs($analyst)->get('/admin/scheduled-messages')->assertForbidden();
        $this->actingAs($analyst)->get('/admin/webinars')->assertForbidden();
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
