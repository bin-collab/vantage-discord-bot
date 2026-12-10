<?php

namespace Tests\Feature\Ai;

use App\Enums\AiDecisionType;
use App\Enums\StaffRole;
use App\Enums\TicketStatus;
use App\Filament\Resources\Tickets\Pages\ListTickets;
use App\Filament\Resources\Tickets\Pages\ViewTicket;
use App\Filament\Resources\Tickets\TicketResource;
use App\Models\DiscordChannel;
use App\Models\DiscordServer;
use App\Models\KnowledgeBase;
use App\Models\KnowledgeDocument;
use App\Models\Role;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\User;
use App\Services\AI\AiFaqService;
use App\Services\AI\DocumentChunkerService;
use App\Services\Ticket\TicketService;
use Database\Seeders\KnowledgeAndTicketSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\TestCase;

class AiFaqAndTicketTest extends TestCase
{
    use RefreshDatabase;

    private string $secret = 'test-ai-ticket-secret';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RbacSeeder::class, KnowledgeAndTicketSeeder::class]);
        config()->set('discord.internal_api.secret', $this->secret);
        config()->set('discord.bot.control_url', 'http://127.0.0.1:3100');
        config()->set('ai.base_url', 'https://api.openlux.ai');
        config()->set('ai.api_key', 'test-api-key');
        config()->set('ai.model', 'gpt-5.4-mini');
    }

    public function test_ai_faq_retrieves_approved_knowledge_and_ignores_unapproved_docs(): void
    {
        $kb = KnowledgeBase::query()->firstOrFail();
        $draft = KnowledgeDocument::query()->create([
            'knowledge_base_id' => $kb->getKey(),
            'title' => '未批准内部草稿',
            'file_type' => 'manual',
            'raw_content' => '秘密代号 X9988 只在未批准草稿中出现。',
            'is_approved' => false,
        ]);
        app(DocumentChunkerService::class)->indexDocument($draft);

        Http::fake([
            'https://api.openlux.ai/v1/chat/completions' => Http::response([
                'model' => 'gpt-5.4-mini',
                'choices' => [
                    ['message' => ['content' => 'Vantage 合作伙伴返佣通常按日结或周结周期结算至代理后台。']],
                ],
            ], 200),
        ]);

        $this->postSigned('/api/internal/ai/ask', [
            'discord_user_id' => '7001',
            'username' => 'partner_test',
            'question' => '合作伙伴返佣结算周期是怎样的？',
        ])->assertOk()
            ->assertJson([
                'decision_type' => AiDecisionType::Answered->value,
            ]);

        $this->postSigned('/api/internal/ai/ask', [
            'discord_user_id' => '7001',
            'username' => 'partner_test',
            'question' => '秘密代号 X9988 是什么？',
        ])->assertOk()
            ->assertJson([
                'decision_type' => AiDecisionType::EscalatedLowConfidence->value,
                'should_offer_ticket' => true,
            ]);
    }

    public function test_ai_strictly_refuses_trading_and_investment_advice(): void
    {
        Http::fake();

        $this->postSigned('/api/internal/ai/ask', [
            'discord_user_id' => '7002',
            'username' => 'trader_partner',
            'question' => '请问今天黄金适合买涨还是做空？给个止损点位和交易建议',
        ])->assertOk()
            ->assertJson([
                'decision_type' => AiDecisionType::RefusedInvestmentAdvice->value,
                'answer' => AiFaqService::INVESTMENT_REFUSAL_MESSAGE,
            ]);

        Http::assertNothingSent();
        $this->assertDatabaseHas('audit_logs', ['action' => 'ai.refused_investment_advice']);
    }

    public function test_ai_post_output_guardrail_blocks_accidental_advice_from_llm(): void
    {
        Http::fake([
            'https://api.openlux.ai/v1/chat/completions' => Http::response([
                'model' => 'gpt-5.4-mini',
                'choices' => [
                    ['message' => ['content' => '建议您重仓买涨黄金，保本稳赚不赔。']],
                ],
            ], 200),
        ]);

        $this->postSigned('/api/internal/ai/ask', [
            'discord_user_id' => '7003',
            'username' => 'partner_three',
            'question' => '合作伙伴等级晋升和营销素材规范有哪些？',
        ])->assertOk()
            ->assertJson([
                'decision_type' => AiDecisionType::RefusedInvestmentAdvice->value,
                'answer' => AiFaqService::INVESTMENT_REFUSAL_MESSAGE,
            ]);
    }

    public function test_account_and_withdrawal_questions_auto_escalate_to_ticket(): void
    {
        $this->postSigned('/api/internal/ai/ask', [
            'discord_user_id' => '7004',
            'username' => 'partner_four',
            'question' => '我的出金已经两天还没到账，帮忙查一下',
        ])->assertOk()
            ->assertJson([
                'decision_type' => AiDecisionType::EscalatedAccountIssue->value,
            ]);

        $this->assertDatabaseHas('tickets', [
            'discord_user_id' => '7004',
            'source' => 'ai_escalation',
        ]);
    }

    public function test_ticket_lifecycle_internal_notes_and_discord_thread_relay(): void
    {
        $server = DiscordServer::query()->create([
            'guild_id' => '1575351957583831103',
            'name' => 'Vantage Partners',
        ]);

        $this->postSigned('/api/internal/tickets', [
            'guild_id' => $server->guild_id,
            'channel_id' => '1001',
            'thread_id' => '555999',
            'discord_user_id' => '7005',
            'username' => 'partner_five',
            'category_code' => 'account',
            'subject' => 'IB 后台登录问题',
            'description' => '无法登录合作伙伴后台，提示二次验证错误',
        ])->assertCreated()
            ->assertJson([
                'acknowledged' => true,
                'status' => TicketStatus::New->value,
            ]);

        $ticket = Ticket::query()->where('discord_thread_id', '555999')->firstOrFail();
        $support = $this->createUserWithRole(StaffRole::Support);
        $ticketService = app(TicketService::class);

        $ticketService->assignTicket($ticket, $support, $support, '接手处理');
        $this->assertSame(TicketStatus::Assigned, $ticket->fresh()->status);

        Http::fake([
            'http://127.0.0.1:3100/actions/send-message' => Http::response(['discord_message_id' => '998877'], 200),
        ]);

        $ticketService->addReply($ticket->fresh(), '内部排查：账号未锁定', 'staff', $support, isInternal: true);
        Http::assertNothingSent();

        $ticketService->addReply($ticket->fresh(), '您好，已为您重置后台验证状态，请重试登录。', 'staff', $support, isInternal: false);
        Http::assertSent(fn ($request) => $request->url() === 'http://127.0.0.1:3100/actions/send-message'
            && $request['channel_id'] === '555999');

        $fresh = $ticket->fresh();
        $this->assertNotNull($fresh->first_response_at);
        $this->assertSame(TicketStatus::WaitingPartner, $fresh->status);

        $this->postSigned('/api/internal/tickets/reply', [
            'discord_thread_id' => '555999',
            'discord_user_id' => '7005',
            'username' => 'partner_five',
            'message' => '已经可以正常登录了，谢谢！',
        ])->assertOk()->assertJson(['acknowledged' => true]);

        $this->assertSame(TicketStatus::InProgress, $ticket->fresh()->status);

        $ticketService->updateStatus($ticket->fresh(), TicketStatus::Resolved, $support);
        $this->assertNotNull($ticket->fresh()->resolved_at);
    }

    public function test_compliance_tickets_are_isolated_from_regular_support_staff(): void
    {
        $complianceCategory = TicketCategory::query()->where('code', 'compliance')->firstOrFail();
        $complianceTicket = app(TicketService::class)->createTicket([
            'discord_user_id' => '7006',
            'category_id' => $complianceCategory->getKey(),
            'subject' => '疑似违规推广投诉',
            'description' => '匿名举报竞争券商拉人行为',
        ]);

        $support = $this->createUserWithRole(StaffRole::Support);
        $compliance = $this->createUserWithRole(StaffRole::Compliance);

        $this->assertFalse($support->can('view', $complianceTicket));
        $this->assertTrue($compliance->can('view', $complianceTicket));

        $this->actingAs($support)
            ->get("/admin/tickets/{$complianceTicket->getKey()}")
            ->assertNotFound();

        $this->actingAs($support)
            ->get('/admin/tickets')
            ->assertOk()
            ->assertDontSee($complianceTicket->ticket_number);

        $this->actingAs($compliance)
            ->get("/admin/tickets/{$complianceTicket->getKey()}")
            ->assertOk();
    }

    public function test_authorized_staff_can_reply_directly_in_discord_thread(): void
    {
        $server = DiscordServer::query()->create([
            'guild_id' => '1575351957583831103',
            'name' => 'Vantage Partners',
        ]);

        $category = TicketCategory::query()->where('code', 'account')->firstOrFail();
        $ticket = app(TicketService::class)->createTicket([
            'server_id' => $server->getKey(),
            'discord_user_id' => '7009',
            'discord_thread_id' => '666111',
            'category_id' => $category->getKey(),
            'subject' => '返佣后台查询',
            'description' => '需要专员协助核对',
        ]);

        $support = $this->createUserWithRole(StaffRole::Support);
        $support->forceFill(['discord_user_id' => '888001'])->save();

        Http::fake();

        $this->postSigned('/api/internal/tickets/reply', [
            'discord_thread_id' => '666111',
            'discord_user_id' => '888001',
            'username' => 'support_agent',
            'discord_message_id' => 'msg-100',
            'message' => '您好，我已经为您核对完毕。',
        ])->assertOk()->assertJson([
            'acknowledged' => true,
            'sender_type' => 'staff',
            'ticket_number' => $ticket->ticket_number,
        ]);

        Http::assertNothingSent();

        $fresh = $ticket->fresh();
        $this->assertNotNull($fresh->first_response_at);
        $this->assertSame(TicketStatus::WaitingPartner, $fresh->status);
        $this->assertDatabaseHas('ticket_messages', [
            'ticket_id' => $ticket->getKey(),
            'sender_type' => 'staff',
            'sender_id' => (string) $support->getKey(),
            'discord_message_id' => 'msg-100',
        ]);

        $this->postSigned('/api/internal/tickets/reply', [
            'discord_thread_id' => '666111',
            'discord_user_id' => '999999',
            'username' => 'random_user',
            'message' => '路人插话',
        ])->assertForbidden();

        $complianceCategory = TicketCategory::query()->where('code', 'compliance')->firstOrFail();
        $complianceTicket = app(TicketService::class)->createTicket([
            'server_id' => $server->getKey(),
            'discord_user_id' => '7010',
            'discord_thread_id' => '666222',
            'category_id' => $complianceCategory->getKey(),
            'subject' => '合规调查',
            'description' => '敏感合规问题',
        ]);

        $this->postSigned('/api/internal/tickets/reply', [
            'discord_thread_id' => '666222',
            'discord_user_id' => '888001',
            'username' => 'support_agent',
            'message' => '普通客服尝试回复合规单',
        ])->assertForbidden();
    }

    public function test_ticket_creation_scopes_to_requested_guild_and_logs_relay_failures(): void
    {
        $firstServer = DiscordServer::query()->create([
            'guild_id' => '111000111000',
            'name' => 'First Guild',
            'is_active' => true,
        ]);
        $secondServer = DiscordServer::query()->create([
            'guild_id' => '222000222000',
            'name' => 'Second Guild',
            'is_active' => true,
        ]);

        $this->postSigned('/api/internal/tickets', [
            'guild_id' => $secondServer->guild_id,
            'channel_id' => '2001',
            'thread_id' => '999888',
            'discord_user_id' => '7020',
            'username' => 'guild_two_partner',
            'category_code' => 'account',
            'subject' => '多服务器归属测试',
            'description' => '应关联到第二个服务器',
        ])->assertCreated();

        $ticket = Ticket::query()->where('discord_thread_id', '999888')->firstOrFail();
        $this->assertSame($secondServer->getKey(), $ticket->server_id);
        $this->assertNotSame($firstServer->getKey(), $ticket->server_id);

        Http::fake([
            'http://127.0.0.1:3100/actions/send-message' => Http::response(['message' => 'Bot offline'], 500),
        ]);

        $support = $this->createUserWithRole(StaffRole::Support);
        $entry = app(TicketService::class)->addReply(
            ticket: $ticket,
            message: '后台尝试同步回复到线程',
            senderType: 'staff',
            staffUser: $support,
            isInternal: false,
        );

        $this->assertDatabaseHas('ticket_messages', [
            'id' => $entry->getKey(),
            'message' => '后台尝试同步回复到线程',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'ticket.discord_relay_failed',
            'resource_id' => (string) $ticket->getKey(),
            'result' => 'failure',
        ]);
    }

    public function test_ticket_assignment_updates_view_records_handoff_notifies_discord_and_allows_claim(): void
    {
        $server = DiscordServer::query()->create([
            'guild_id' => '1575351957583831103',
            'name' => 'Vantage Partners',
        ]);

        $category = TicketCategory::query()->where('code', 'account')->firstOrFail();
        $ticket = app(TicketService::class)->createTicket([
            'server_id' => $server->getKey(),
            'discord_user_id' => '7030',
            'discord_thread_id' => '777111',
            'category_id' => $category->getKey(),
            'subject' => '专员指派联动测试',
            'description' => '需要专员跟进',
        ]);

        $owner = $this->createUserWithRole(StaffRole::Owner);
        $admin = $this->createUserWithRole(StaffRole::Admin);
        $support = $this->createUserWithRole(StaffRole::Support);
        $support->forceFill(['discord_user_id' => '888099'])->save();

        $assignableOptions = TicketResource::assignableStaffOptions(false);
        $this->assertArrayNotHasKey($owner->getKey(), $assignableOptions);
        $this->assertArrayHasKey($admin->getKey(), $assignableOptions);
        $this->assertArrayHasKey($support->getKey(), $assignableOptions);

        Http::fake([
            'http://127.0.0.1:3100/actions/send-message' => Http::response(['discord_message_id' => '555666'], 200),
        ]);

        Livewire::actingAs($admin)
            ->test(ViewTicket::class, ['record' => $ticket->getKey()])
            ->callAction('assignStaff', data: [
                'assigned_to' => $support->getKey(),
                'notes' => '请核对出金渠道状态',
            ])
            ->assertSee($support->name)
            ->assertSee('请核对出金渠道状态');

        Http::assertSent(fn ($request) => $request->url() === 'http://127.0.0.1:3100/actions/send-message'
            && $request['channel_id'] === '777111'
            && str_contains((string) $request['content'], '<@888099>'));

        $this->assertSame($support->getKey(), $ticket->fresh()->assigned_to);
        $this->assertSame(TicketStatus::Assigned, $ticket->fresh()->status);
        $this->assertDatabaseHas('ticket_assignments', [
            'ticket_id' => $ticket->getKey(),
            'assigned_to' => $support->getKey(),
            'notes' => '请核对出金渠道状态',
        ]);
        $this->assertDatabaseHas('ticket_messages', [
            'ticket_id' => $ticket->getKey(),
            'is_internal' => true,
        ]);

        $unassignedTicket = app(TicketService::class)->createTicket([
            'server_id' => $server->getKey(),
            'discord_user_id' => '7031',
            'category_id' => $category->getKey(),
            'subject' => '待认领测试',
            'description' => '等待认领',
        ]);

        Livewire::actingAs($support)
            ->test(ListTickets::class)
            ->callTableAction('claim', $unassignedTicket)
            ->callAction('exportCsv')
            ->assertFileDownloaded();

        $this->assertSame($support->getKey(), $unassignedTicket->fresh()->assigned_to);
        $this->assertSame(TicketStatus::Assigned, $unassignedTicket->fresh()->status);
    }

    public function test_ticket_assignment_to_target_channel_creates_new_private_thread_and_updates_ticket(): void
    {
        $server = DiscordServer::query()->create([
            'guild_id' => '1575351957583831103',
            'name' => 'Vantage Partners',
        ]);

        DiscordChannel::query()->create([
            'server_id' => $server->getKey(),
            'channel_id' => '999001',
            'name' => '一般工单',
            'channel_type' => 'text',
            'position' => 1,
            'is_active' => true,
        ]);

        DiscordChannel::query()->create([
            'server_id' => $server->getKey(),
            'channel_id' => '999002',
            'name' => '出金专员频道',
            'channel_type' => 'text',
            'position' => 2,
            'is_active' => true,
        ]);

        $category = TicketCategory::query()->where('code', 'account')->firstOrFail();
        $ticket = app(TicketService::class)->createTicket([
            'server_id' => $server->getKey(),
            'discord_user_id' => '7030',
            'discord_channel_id' => '999001',
            'discord_thread_id' => '777111',
            'category_id' => $category->getKey(),
            'subject' => '跨频道分配测试',
            'description' => '需要转移到出金专员频道处理',
        ]);

        $owner = $this->createUserWithRole(StaffRole::Owner);
        $admin = $this->createUserWithRole(StaffRole::Admin);
        $support = $this->createUserWithRole(StaffRole::Support);
        $support->forceFill(['discord_user_id' => '888099'])->save();

        $assignableOptions = TicketResource::assignableStaffOptions(false);
        $this->assertArrayNotHasKey($owner->getKey(), $assignableOptions);
        $this->assertArrayHasKey($admin->getKey(), $assignableOptions);
        $this->assertArrayHasKey($support->getKey(), $assignableOptions);

        Http::fake([
            'http://127.0.0.1:3100/actions/create-ticket-thread' => Http::response([
                'thread_id' => '777999',
                'channel_id' => '999002',
                'discord_message_id' => '555999',
            ], 200),
        ]);

        Livewire::actingAs($admin)
            ->test(ViewTicket::class, ['record' => $ticket->getKey()])
            ->callAction('assignStaff', data: [
                'assigned_to' => $support->getKey(),
                'target_channel_id' => '999002',
                'notes' => '转交出金专员频道处理',
            ])
            ->assertSee($support->name)
            ->assertSee('#出金专员频道');

        Http::assertSent(fn ($request) => $request->url() === 'http://127.0.0.1:3100/actions/create-ticket-thread'
            && $request['guild_id'] === '1575351957583831103'
            && $request['channel_id'] === '999002'
            && $request['partner_discord_id'] === '7030'
            && $request['staff_discord_id'] === '888099'
            && $request['previous_thread_id'] === '777111');

        $fresh = $ticket->fresh();
        $this->assertSame($support->getKey(), $fresh->assigned_to);
        $this->assertSame('999002', $fresh->discord_channel_id);
        $this->assertSame('777999', $fresh->discord_thread_id);
        $this->assertSame(TicketStatus::Assigned, $fresh->status);

        $this->assertDatabaseHas('ticket_messages', [
            'ticket_id' => $ticket->getKey(),
            'is_internal' => true,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'ticket.assigned',
            'resource_id' => (string) $ticket->getKey(),
            'result' => 'success',
        ]);
    }

    public function test_ticket_category_default_channel_and_assignee_auto_route_new_tickets(): void
    {
        $server = DiscordServer::query()->create([
            'guild_id' => '1575351957583831103',
            'name' => 'Vantage Partners',
            'is_active' => true,
        ]);

        $support = $this->createUserWithRole(StaffRole::Support);
        $support->forceFill(['discord_user_id' => '888099'])->save();

        $category = TicketCategory::query()->where('code', 'account')->firstOrFail();
        $category->forceFill([
            'default_channel_id' => '999002',
            'default_assignee_id' => $support->getKey(),
        ])->save();

        $response = $this->postSigned('/api/internal/tickets', [
            'guild_id' => '1575351957583831103',
            'channel_id' => '999001',
            'discord_user_id' => '7030',
            'username' => 'partner_test',
            'category_code' => 'account',
            'subject' => '默认路由测试工单',
            'description' => '请帮我处理账户问题',
        ])->assertCreated()
            ->assertJson([
                'acknowledged' => true,
                'status' => TicketStatus::Assigned->value,
                'target_channel_id' => '999002',
                'staff_discord_id' => '888099',
                'staff_name' => $support->name,
            ]);

        $ticketId = $response->json('ticket_id');
        $ticket = Ticket::query()->findOrFail($ticketId);

        $this->assertSame('999002', $ticket->discord_channel_id);
        $this->assertSame($support->getKey(), $ticket->assigned_to);
        $this->assertSame(TicketStatus::Assigned, $ticket->status);

        $this->postSigned("/api/internal/tickets/{$ticket->getKey()}/thread", [
            'channel_id' => '999002',
            'thread_id' => '777888',
        ])->assertOk()
            ->assertJson([
                'acknowledged' => true,
                'discord_channel_id' => '999002',
                'discord_thread_id' => '777888',
            ]);

        $this->assertSame('777888', $ticket->fresh()->discord_thread_id);
        $this->assertDatabaseHas('ticket_assignments', [
            'ticket_id' => $ticket->getKey(),
            'assigned_to' => $support->getKey(),
        ]);

        // Prevent overwriting an already-attached ticket thread via internal attachThread endpoint.
        $this->postSigned("/api/internal/tickets/{$ticket->getKey()}/thread", [
            'channel_id' => '999002',
            'thread_id' => '999999',
        ])->assertStatus(409)
            ->assertJson(['acknowledged' => false]);
        $this->assertSame('777888', $ticket->fresh()->discord_thread_id);

        // Compliance-only category must not auto-assign a default assignee lacking compliance.manage.
        $category->forceFill(['is_compliance_only' => true])->save();
        $complianceTicket = $this->postSigned('/api/internal/tickets', [
            'guild_id' => '1575351957583831103',
            'channel_id' => '999001',
            'discord_user_id' => '7030',
            'username' => 'partner_test',
            'category_code' => 'account',
            'subject' => '合规分类权限隔离测试',
            'description' => '不应自动分配给无合规权限的客服',
        ])->assertCreated()
            ->assertJson([
                'acknowledged' => true,
                'status' => TicketStatus::New->value,
                'staff_discord_id' => null,
            ]);

        $this->assertNull(Ticket::query()->findOrFail($complianceTicket->json('ticket_id'))->assigned_to);
    }

    public function test_faq_retrieval_matches_traditional_and_simplified_chinese_automatically(): void
    {
        $kb = KnowledgeBase::query()->create([
            'name' => '繁簡通用測試知識庫',
            'code' => 'trad_simp_test',
            'is_active' => true,
        ]);

        $doc = KnowledgeDocument::query()->create([
            'knowledge_base_id' => $kb->getKey(),
            'title' => '註冊Vantage及開設真實交易帳戶程序',
            'source_type' => 'manual',
            'raw_content' => '請前往合作夥伴後台填寫註冊資料並完成真實交易帳戶開設驗證。',
            'version' => 1,
            'is_approved' => true,
        ]);

        app(DocumentChunkerService::class)->indexDocument($doc);

        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::response([
                'model' => 'gpt-4o-mini',
                'choices' => [[
                    'message' => ['content' => '您可以前往合作伙伴后台填写资料完成注册与开户验证。'],
                ]],
            ], 200),
        ]);

        $result = app(AiFaqService::class)->ask([
            'discord_user_id' => '7099',
            'username' => 'tester',
            'question' => '如何注册真实交易账户',
        ]);

        $this->assertSame(AiDecisionType::Answered->value, $result['decision_type']);
        $this->assertGreaterThanOrEqual(0.25, $result['confidence']);
        $this->assertNotEmpty($result['sources']);
    }

    public function test_faq_falls_back_to_llm_catalog_routing_for_synonym_questions(): void
    {
        $kb = KnowledgeBase::query()->create([
            'name' => '同义词测试知识库',
            'code' => 'synonym_test',
            'is_active' => true,
        ]);

        $doc = KnowledgeDocument::query()->create([
            'knowledge_base_id' => $kb->getKey(),
            'title' => 'Vantage 合作伙伴入驻与账号开通流程',
            'source_type' => 'manual',
            'raw_content' => '申请人需提交身份证明与合作渠道资料，审核通过后即可开通专属管理后台。',
            'version' => 1,
            'is_approved' => true,
        ]);

        app(DocumentChunkerService::class)->indexDocument($doc);

        Http::fake([
            'https://api.openlux.ai/v1/chat/completions' => Http::sequence()
                ->push([
                    'model' => 'gpt-4o-mini',
                    'choices' => [[
                        'message' => ['content' => "[{$doc->getKey()}]"],
                    ]],
                ], 200)
                ->push([
                    'model' => 'gpt-4o-mini',
                    'choices' => [[
                        'message' => ['content' => '您可以提交身份证明与合作渠道资料完成入驻开通。'],
                    ]],
                ], 200),
        ]);

        // "怎么开户" has zero literal token overlap with the doc title/content above.
        $result = app(AiFaqService::class)->ask([
            'discord_user_id' => '7100',
            'username' => 'synonym_tester',
            'question' => '怎么开户',
        ]);

        $this->assertSame(AiDecisionType::Answered->value, $result['decision_type']);
        $this->assertSame(['Vantage 合作伙伴入驻与账号开通流程'], $result['sources']);
        $this->assertStringContainsString('身份证明', $result['answer']);
    }

    public function test_knowledge_document_preserves_manual_raw_content_edits_even_when_file_path_exists(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('knowledge-documents/sample.txt', '来自文件的原始内容');

        $kb = KnowledgeBase::query()->firstOrFail();
        $doc = KnowledgeDocument::query()->create([
            'knowledge_base_id' => $kb->getKey(),
            'title' => '手动补充正文测试',
            'file_type' => 'txt',
            'file_path' => 'knowledge-documents/sample.txt',
            'raw_content' => '来自文件的原始内容\n\n管理员补充的自定义说明：周末客服值班时间 10:00-18:00',
            'is_approved' => true,
        ]);

        app(DocumentChunkerService::class)->indexDocument($doc);

        $fresh = $doc->fresh('chunks');
        $this->assertStringContainsString('管理员补充的自定义说明', (string) $fresh->raw_content);
        $this->assertStringContainsString('管理员补充的自定义说明', (string) $fresh->chunks->pluck('content')->implode("\n"));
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
