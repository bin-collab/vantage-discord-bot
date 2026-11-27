<?php

namespace Tests\Feature\Analytics;

use App\Enums\AiDecisionType;
use App\Enums\StaffRole;
use App\Enums\TicketStatus;
use App\Models\ActivityEvent;
use App\Models\AiConversation;
use App\Models\DiscordChannel;
use App\Models\DiscordServer;
use App\Models\ModerationEvent;
use App\Models\Partner;
use App\Models\Role;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\User;
use App\Models\Webinar;
use App\Models\WebinarAttendance;
use App\Models\WebinarRegistration;
use App\Services\Analytics\AnalyticsService;
use Database\Seeders\KnowledgeAndTicketSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnalyticsAndReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RbacSeeder::class, KnowledgeAndTicketSeeder::class]);
    }

    public function test_monthly_report_aggregates_all_kpis_and_supports_csv_and_markdown_exports(): void
    {
        $server = DiscordServer::query()->create(['guild_id' => '1575351957583831103', 'name' => 'Vantage']);
        $channel = DiscordChannel::query()->create([
            'server_id' => $server->getKey(),
            'channel_id' => '1001',
            'name' => 'partner-chat',
            'channel_type' => 'text',
        ]);

        $now = now()->utc();
        $month = $now->format('Y-m');

        Partner::query()->create([
            'server_id' => $server->getKey(),
            'discord_user_id' => '5001',
            'username' => 'alpha',
            'joined_at' => $now,
        ]);

        ActivityEvent::query()->create([
            'server_id' => $server->getKey(),
            'channel_id' => '1001',
            'discord_user_id' => '5001',
            'event_type' => 'message_created',
            'occurred_at' => $now,
        ]);
        ActivityEvent::query()->create([
            'server_id' => $server->getKey(),
            'channel_id' => '1001',
            'discord_user_id' => '5002',
            'event_type' => 'message_created',
            'occurred_at' => $now,
        ]);

        $category = TicketCategory::query()->where('code', 'general_support')->firstOrFail();
        $ticket = Ticket::query()->create([
            'ticket_number' => 'PCMS-202611-0001',
            'server_id' => $server->getKey(),
            'category_id' => $category->getKey(),
            'subject' => 'Test Ticket',
            'description' => 'Help needed',
            'status' => TicketStatus::Resolved,
            'first_response_at' => $now->copy()->addMinutes(30),
            'resolved_at' => $now->copy()->addMinutes(90),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $ticket->forceFill([
            'created_at' => $now,
            'first_response_at' => $now->copy()->addMinutes(30),
            'resolved_at' => $now->copy()->addMinutes(90),
        ])->save();

        AiConversation::query()->create([
            'server_id' => $server->getKey(),
            'discord_user_id' => '5001',
            'question' => '返佣结算周期？',
            'answer' => '日结或周结',
            'decision_type' => AiDecisionType::Answered,
            'sources_json' => ['合作伙伴返佣结算周期说明'],
            'created_at' => $now,
        ]);
        AiConversation::query()->create([
            'server_id' => $server->getKey(),
            'discord_user_id' => '5002',
            'question' => '未知内部制度？',
            'answer' => '请转人工',
            'decision_type' => AiDecisionType::EscalatedLowConfidence,
            'sources_json' => [],
            'created_at' => $now,
        ]);

        $webinar = Webinar::query()->create([
            'server_id' => $server->getKey(),
            'title' => 'Monthly Briefing',
            'start_at' => $now,
        ]);
        WebinarRegistration::query()->create(['webinar_id' => $webinar->getKey(), 'discord_user_id' => '5001']);
        WebinarRegistration::query()->create(['webinar_id' => $webinar->getKey(), 'discord_user_id' => '5002']);
        WebinarAttendance::query()->create(['webinar_id' => $webinar->getKey(), 'discord_user_id' => '5001', 'attended' => true]);

        ModerationEvent::query()->create([
            'server_id' => $server->getKey(),
            'channel_id' => '1001',
            'discord_user_id' => '5009',
            'matched_content' => 'spam',
            'risk_level' => 'medium',
            'action_taken' => 'delete_message',
            'created_at' => $now,
        ]);

        $analyst = $this->createUserWithRole(StaffRole::Analyst);
        $service = app(AnalyticsService::class);

        $daily = $service->aggregateDay($now, $server);
        $this->assertSame(2, $daily->dau);
        $this->assertSame(2, $daily->messages_count);

        $report = $service->generateMonthlyReport($month, $server, $analyst);
        $this->assertSame(2, $report->mau);
        $this->assertSame(1, $report->new_members);
        $this->assertSame(2, $report->messages_count);
        $this->assertEquals(30.0, $report->avg_first_response_minutes);
        $this->assertEquals(90.0, $report->avg_resolution_minutes);
        $this->assertSame(2, $report->ai_questions_count);
        $this->assertEquals(50.0, $report->ai_escalation_rate);
        $this->assertEquals(50.0, $report->webinar_attendance_rate);
        $this->assertSame(1, $report->moderation_events_count);
        $this->assertSame('合作伙伴返佣结算周期说明', $report->top_faqs_json[0]['title']);
        $this->assertSame('未知内部制度？', $report->unresolved_questions_json[0]['question']);
        $this->assertSame('partner-chat', $report->channel_breakdown_json[0]['channel_name']);

        $csv = $service->buildCsvExport($report, $analyst);
        $this->assertStringContainsString('月活跃成员数 (MAU)', $csv);
        $this->assertStringContainsString('50%', $csv);

        $markdown = $service->buildMarkdownExport($report, $analyst);
        $this->assertStringContainsString('合作伙伴返佣结算周期说明', $markdown);
        $this->assertDatabaseHas('audit_logs', ['action' => 'analytics.report_exported']);
    }

    public function test_monthly_report_sql_aggregation_handles_multiday_dau_and_sanitizes_exports(): void
    {
        $server = DiscordServer::query()->create(['guild_id' => '1575351957583831109', 'name' => 'Vantage Export']);
        DiscordChannel::query()->create([
            'server_id' => $server->getKey(),
            'channel_id' => '2001',
            'name' => 'general',
            'channel_type' => 'text',
        ]);

        $dayOne = now()->utc()->startOfMonth()->addHours(10);
        $dayTwo = $dayOne->copy()->addDay();

        ActivityEvent::query()->create([
            'server_id' => $server->getKey(),
            'channel_id' => '2001',
            'discord_user_id' => 'u1',
            'event_type' => 'message_created',
            'occurred_at' => $dayOne,
        ]);
        ActivityEvent::query()->create([
            'server_id' => $server->getKey(),
            'channel_id' => '2001',
            'discord_user_id' => 'u2',
            'event_type' => 'message_created',
            'occurred_at' => $dayOne,
        ]);
        ActivityEvent::query()->create([
            'server_id' => $server->getKey(),
            'channel_id' => '2001',
            'discord_user_id' => 'u1',
            'event_type' => 'message_created',
            'occurred_at' => $dayTwo,
        ]);

        AiConversation::query()->create([
            'server_id' => $server->getKey(),
            'discord_user_id' => 'u1',
            'question' => "[click](https://evil.test)\n# injected",
            'answer' => '请转人工',
            'decision_type' => AiDecisionType::EscalatedLowConfidence,
            'sources_json' => [],
            'created_at' => $dayOne,
        ]);

        $analyst = $this->createUserWithRole(StaffRole::Analyst);
        $service = app(AnalyticsService::class);
        $report = $service->generateMonthlyReport($dayOne->format('Y-m'), $server, $analyst);

        $this->assertSame(2, $report->mau);
        $this->assertSame(3, $report->messages_count);
        $this->assertEquals(1.5, $report->avg_dau);

        $markdown = $service->buildMarkdownExport($report, $analyst);
        $this->assertStringContainsString('\[click\](https://evil.test) \# injected', $markdown);
        $this->assertStringNotContainsString("\n# injected", $markdown);
    }

    public function test_analytics_filament_routes_enforce_permissions(): void
    {
        $analyst = $this->createUserWithRole(StaffRole::Analyst);
        $support = $this->createUserWithRole(StaffRole::Support);

        $this->actingAs($analyst)->get('/admin/monthly-reports')->assertOk();
        $this->actingAs($analyst)->get('/admin/daily-analytics')->assertOk();
        $this->actingAs($analyst)->get('/admin/users')->assertForbidden();

        $this->actingAs($support)->get('/admin/monthly-reports')->assertForbidden();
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
