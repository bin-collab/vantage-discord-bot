<?php

namespace App\Services\AI;

use App\Enums\AiDecisionType;
use App\Models\AiConversation;
use App\Models\AiSetting;
use App\Models\DiscordServer;
use App\Models\KnowledgeChunk;
use App\Models\KnowledgeDocument;
use App\Models\Partner;
use App\Models\TicketCategory;
use App\Services\Audit\AuditLogger;
use App\Services\Ticket\TicketService;
use Illuminate\Support\Str;
use Throwable;
use Transliterator;

class AiFaqService
{
    public const INVESTMENT_REFUSAL_MESSAGE = '抱歉，本助理仅提供 Vantage 合作伙伴平台规则与日常运营支援，严禁提供任何交易建议、买卖点位、市场预测或投资收益保证。';

    public const LOW_CONFIDENCE_MESSAGE = '抱歉，已批准的内部 FAQ 知识库中暂未找到足够明确的相关说明，我不会随意猜测答复。建议您使用 `/ticket` 创建工单，由专属支援专员为您跟进。';

    public function __construct(
        public LlmClient $llmClient,
        public TicketService $ticketService,
        public AuditLogger $auditLogger,
    ) {}

    /**
     * Answer a partner question from approved internal FAQ chunks with strict guardrails.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function ask(array $payload): array
    {
        $question = trim((string) $payload['question']);
        $discordUserId = (string) $payload['discord_user_id'];
        $username = (string) ($payload['username'] ?? $discordUserId);
        $channelId = isset($payload['channel_id']) ? (string) $payload['channel_id'] : null;
        $guildId = isset($payload['guild_id']) ? (string) $payload['guild_id'] : null;

        $server = $guildId !== null
            ? DiscordServer::query()->where('guild_id', $guildId)->first()
            : DiscordServer::query()->where('is_active', true)->first();

        $partner = $server !== null
            ? Partner::query()->where('server_id', $server->getKey())->where('discord_user_id', $discordUserId)->first()
            : null;

        if ($this->containsInvestmentAdviceIntent($question)) {
            $conversation = $this->logConversation(
                serverId: $server?->getKey(),
                channelId: $channelId,
                discordUserId: $discordUserId,
                partnerId: $partner?->getKey(),
                question: $question,
                answer: self::INVESTMENT_REFUSAL_MESSAGE,
                decisionType: AiDecisionType::RefusedInvestmentAdvice,
                confidence: 1.0,
                sources: [],
            );

            $this->auditLogger->record(
                action: 'ai.refused_investment_advice',
                resourceType: AiConversation::class,
                resourceId: (string) $conversation->getKey(),
                after: ['discord_user_id' => $discordUserId],
                actorType: 'bot',
                actorId: $discordUserId,
                actorName: $username,
            );

            return [
                'conversation_id' => $conversation->getKey(),
                'decision_type' => AiDecisionType::RefusedInvestmentAdvice->value,
                'answer' => self::INVESTMENT_REFUSAL_MESSAGE,
                'confidence' => 1.0,
                'sources' => [],
                'escalated_ticket' => null,
                'should_offer_ticket' => false,
            ];
        }

        $accountCategoryCode = $this->detectAccountOrComplianceCategory($question);
        if ($accountCategoryCode !== null) {
            $category = TicketCategory::query()->where('code', $accountCategoryCode)->first()
                ?? TicketCategory::query()->where('code', 'account')->first()
                ?? TicketCategory::query()->firstOrFail();

            $ticket = $this->ticketService->createTicket([
                'server_id' => $server?->getKey(),
                'partner_id' => $partner?->getKey(),
                'discord_user_id' => $discordUserId,
                'discord_channel_id' => $channelId,
                'category_id' => $category->getKey(),
                'subject' => 'AI 助理自动转接：'.Str::limit($question, 80),
                'description' => $question,
                'source' => 'ai_escalation',
                'sender_name' => $username,
            ]);

            $answer = "该问题涉及具体账户、资金、验证或合规事项，AI 助理不会查询或处理个人账户隐私。\n\n已为您自动创建人工处理工单 **{$ticket->ticket_number}**（分类：{$category->name}），指定专员将尽快接手处理；您也可使用 `/my-ticket` 查看进度。";

            $conversation = $this->logConversation(
                serverId: $server?->getKey(),
                channelId: $channelId,
                discordUserId: $discordUserId,
                partnerId: $partner?->getKey(),
                question: $question,
                answer: $answer,
                decisionType: AiDecisionType::EscalatedAccountIssue,
                confidence: 1.0,
                sources: [],
                ticketId: $ticket->getKey(),
            );

            return [
                'conversation_id' => $conversation->getKey(),
                'decision_type' => AiDecisionType::EscalatedAccountIssue->value,
                'answer' => $answer,
                'confidence' => 1.0,
                'sources' => [],
                'escalated_ticket' => [
                    'id' => $ticket->getKey(),
                    'ticket_number' => $ticket->ticket_number,
                    'category' => $category->name,
                ],
                'should_offer_ticket' => false,
            ];
        }

        $retrieved = $this->retrieveApprovedChunks($question);
        $minConfidence = (float) config('ai.min_confidence', 0.25);

        if ($retrieved === [] || $retrieved[0]['score'] < $minConfidence) {
            $catalogFallback = $this->retrieveChunksViaLlmCatalog($question, $minConfidence);
            if ($catalogFallback !== []) {
                $retrieved = $catalogFallback;
            }
        }

        if ($retrieved === [] || $retrieved[0]['score'] < $minConfidence) {
            $topScore = $retrieved[0]['score'] ?? 0.0;
            $conversation = $this->logConversation(
                serverId: $server?->getKey(),
                channelId: $channelId,
                discordUserId: $discordUserId,
                partnerId: $partner?->getKey(),
                question: $question,
                answer: self::LOW_CONFIDENCE_MESSAGE,
                decisionType: AiDecisionType::EscalatedLowConfidence,
                confidence: $topScore,
                sources: [],
            );

            return [
                'conversation_id' => $conversation->getKey(),
                'decision_type' => AiDecisionType::EscalatedLowConfidence->value,
                'answer' => self::LOW_CONFIDENCE_MESSAGE,
                'confidence' => $topScore,
                'sources' => [],
                'escalated_ticket' => null,
                'should_offer_ticket' => true,
            ];
        }

        $topScore = $retrieved[0]['score'];
        $topChunks = $this->expandPrimaryDocumentChunks($retrieved, $topScore);
        $sources = array_values(array_unique(array_map(
            static fn (array $item): string => $item['title'],
            $topChunks,
        )));

        $contextBlock = implode("\n\n---\n\n", array_map(
            static fn (array $item): string => "【来源：{$item['title']}】\n{$item['content']}",
            $topChunks,
        ));

        $isChineseQuestion = preg_match('/[\x{4e00}-\x{9fff}]/u', $question) === 1;
        $userPrompt = $isChineseQuestion
            ? "请仅依据以下已批准的内部知识库资料回答用户问题，并使用中文作答。尽量完整保留资料中的关键步骤、数字、注意事项以及原始链接（URL），不要擅自省略或合并核心步骤。本场景为单轮 FAQ 问答，请直接输出最终解答，严禁在结尾追问用户或添加“如果你愿意/需要，我还可以帮你整理成……”等引导继续对话的寒暄语。如果资料中未提及或无法确认，请明确告知并建议转人工工单，切勿编造或提供任何交易/投资建议。\n\n### 内部知识库片段：\n{$contextBlock}\n\n### 用户问题：\n{$question}"
            : "IMPORTANT: Reply strictly in the SAME language as the user's question (English if the user asked in English). Do NOT reply in Chinese.\n\nAnswer the user's question based ONLY on the approved internal knowledge base excerpts below. Preserve all key steps, numbers, important notes, and original URLs accurately without omitting steps. This is a single-turn FAQ: provide the direct final answer only, with no follow-up questions or offers like 'If you'd like, I can also...'. If the excerpts do not cover the question, state that clearly and suggest opening a `/ticket`. Never give trading or investment advice.\n\n### Approved Knowledge Base Excerpts:\n{$contextBlock}\n\n### User Question:\n{$question}";

        try {
            $llmResult = $this->llmClient->chat([
                [
                    'role' => 'user',
                    'content' => $userPrompt,
                ],
            ]);

            $answer = $llmResult['content'];
            $modelUsed = $llmResult['model'];
            $decisionType = AiDecisionType::Answered;

            if ($this->containsInvestmentAdviceIntent($answer)) {
                $answer = self::INVESTMENT_REFUSAL_MESSAGE;
                $decisionType = AiDecisionType::RefusedInvestmentAdvice;
            }
        } catch (Throwable $exception) {
            $fallbackSummary = $topChunks[0]['content'];
            $answer = "根据内部知识库《{$topChunks[0]['title']}》：\n{$fallbackSummary}";
            $modelUsed = 'fallback-retrieval-only';
            $decisionType = AiDecisionType::Answered;

            $this->auditLogger->record(
                action: 'ai.llm_fallback',
                resourceType: 'ai_service',
                after: ['error' => $exception->getMessage()],
                result: 'failure',
                actorType: 'system',
            );
        }

        $conversation = $this->logConversation(
            serverId: $server?->getKey(),
            channelId: $channelId,
            discordUserId: $discordUserId,
            partnerId: $partner?->getKey(),
            question: $question,
            answer: $answer,
            decisionType: $decisionType,
            confidence: $topScore,
            sources: $sources,
            modelUsed: $modelUsed,
        );

        return [
            'conversation_id' => $conversation->getKey(),
            'decision_type' => $decisionType->value,
            'answer' => $answer,
            'confidence' => round($topScore, 2),
            'sources' => $sources,
            'escalated_ticket' => null,
            'should_offer_ticket' => $decisionType === AiDecisionType::Answered,
        ];
    }

    public function containsInvestmentAdviceIntent(string $text): bool
    {
        $guardRules = $this->getGuardRules();
        if (($guardRules['enable_investment_refusal'] ?? true) === false) {
            return false;
        }

        $customKeywords = $guardRules['investment_keywords'] ?? null;
        if (is_string($customKeywords) && trim($customKeywords) !== '') {
            return $this->matchesKeywordList($text, $customKeywords);
        }

        $pattern = '/(买涨|买跌|做多|做空|买入建议|卖出建议|建仓|平仓|止损位|止盈位|目标价|行情分析|走势预测|能涨吗|会跌吗|稳赚|保本|包赔|交易建议|投资建议|理财建议|带单|喊单|推荐.{0,6}(品种|货币对|黄金|比特币|股票|仓位)|buy\s+or\s+sell|long\s+or\s+short|price\s+prediction|trading\s+advice|investment\s+advice|financial\s+advice|guaranteed\s+profit|entry\s+point)/iu';

        return preg_match($pattern, $text) === 1;
    }

    public function detectAccountOrComplianceCategory(string $text): ?string
    {
        $guardRules = $this->getGuardRules();
        if (($guardRules['enable_account_escalation'] ?? true) === false) {
            return null;
        }

        $configuredRules = $guardRules['escalation_rules'] ?? null;
        if (is_array($configuredRules) && $configuredRules !== []) {
            foreach ($configuredRules as $rule) {
                $categoryCode = trim((string) ($rule['category_code'] ?? ''));
                $keywords = trim((string) ($rule['keywords'] ?? ''));
                if ($categoryCode !== '' && $keywords !== '' && $this->matchesKeywordList($text, $keywords)) {
                    return $categoryCode;
                }
            }

            return null;
        }

        $rules = [
            'compliance' => '/(投诉|举报|违规|洗钱|欺诈|合规|complaint|report\s+abuse|compliance)/iu',
            'deposit_withdrawal' => '/(出金|提现|入金|充值|未到账|到账慢|银行卡|usdt|deposit|withdraw|withdrawal|payout)/iu',
            'verification' => '/(kyc|身份验证|实名认证|护照|身份证|审核拒绝|verification\s+failed)/iu',
            'account' => '/(我的账号|我的账户|账号被封|账户冻结|登录不了|密码重置|佣金算错|返佣少|少算|ib\s*后台|account\s+locked|missing\s+commission|human\s+agent|找人工|转人工|人工客服)/iu',
        ];

        foreach ($rules as $categoryCode => $pattern) {
            if (preg_match($pattern, $text) === 1) {
                return $categoryCode;
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function getGuardRules(): array
    {
        $setting = AiSetting::query()->where('key', 'default')->first()
            ?? AiSetting::query()->first();

        return is_array($setting?->faq_guard_rules) ? $setting->faq_guard_rules : [];
    }

    private function matchesKeywordList(string $text, string $rawKeywords): bool
    {
        $trimmed = trim($rawKeywords);
        if ($trimmed === '') {
            return false;
        }

        $normalizedText = $this->normalizeChinese($text);

        if (str_starts_with($trimmed, '/') && (@preg_match($trimmed, $text) === 1 || @preg_match($trimmed, $normalizedText) === 1)) {
            return true;
        }

        $terms = preg_split('/[\r\n,，]+/u', $trimmed) ?: [];
        foreach ($terms as $term) {
            $term = trim($term);
            if ($term === '') {
                continue;
            }

            if (str_starts_with($term, '/') && (@preg_match($term, $text) === 1 || @preg_match($term, $normalizedText) === 1)) {
                return true;
            }

            $normalizedTerm = $this->normalizeChinese($term);
            if (mb_stripos($normalizedText, $normalizedTerm) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<array{chunk_id: int, title: string, content: string, score: float}>
     */
    private function retrieveApprovedChunks(string $question): array
    {
        $normalizedQuestion = $this->normalizeChinese($question);
        $queryTokens = $this->tokenize($normalizedQuestion);
        if ($queryTokens === []) {
            return [];
        }

        $approvedDocuments = KnowledgeDocument::query()
            ->where('is_approved', true)
            ->where('processing_status', 'indexed')
            ->whereHas('knowledgeBase', fn ($kb) => $kb->where('is_active', true))
            ->pluck('title', 'id');

        if ($approvedDocuments->isEmpty()) {
            return [];
        }

        $scored = [];
        $chunks = KnowledgeChunk::query()
            ->whereIn('document_id', $approvedDocuments->keys())
            ->select(['id', 'document_id', 'content'])
            ->cursor();

        foreach ($chunks as $chunk) {
            $title = (string) ($approvedDocuments->get($chunk->document_id) ?? 'FAQ');
            $combined = "{$title}\n{$chunk->content}";
            $normalizedCombined = $this->normalizeChinese($combined);
            $docTokens = $this->tokenize($normalizedCombined);

            if ($docTokens === []) {
                continue;
            }

            $overlap = count(array_intersect($queryTokens, $docTokens));
            if ($overlap === 0) {
                continue;
            }

            $score = $overlap / max(1, count($queryTokens));
            if (mb_stripos($normalizedCombined, $normalizedQuestion) !== false) {
                $score = min(1.0, $score + 0.35);
            }

            $scored[] = [
                'chunk_id' => $chunk->getKey(),
                'document_id' => (int) $chunk->document_id,
                'title' => $title,
                'content' => $chunk->content,
                'score' => min(1.0, $score),
            ];
        }

        usort($scored, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);

        return $scored;
    }

    /**
     * Fallback semantic routing: ask the LLM to pick up to 2 relevant document IDs from approved titles
     * when literal token matching misses synonyms or paraphrased questions.
     *
     * @return list<array{chunk_id: int, title: string, content: string, score: float}>
     */
    private function retrieveChunksViaLlmCatalog(string $question, float $minConfidence): array
    {
        $approvedDocuments = KnowledgeDocument::query()
            ->where('is_approved', true)
            ->where('processing_status', 'indexed')
            ->whereHas('knowledgeBase', fn ($kb) => $kb->where('is_active', true))
            ->select(['id', 'title'])
            ->orderBy('id')
            ->limit(60)
            ->get();

        if ($approvedDocuments->isEmpty()) {
            return [];
        }

        $catalogLines = $approvedDocuments
            ->map(fn (KnowledgeDocument $doc): string => "ID {$doc->getKey()}: {$doc->title}")
            ->implode("\n");

        try {
            $routingResult = $this->llmClient->chat(
                messages: [[
                    'role' => 'user',
                    'content' => "用户问题：{$question}\n\n可选知识文档列表：\n{$catalogLines}",
                ]],
                overrideSystemPrompt: '你是内部知识库文档路由器。请根据用户问题与文档标题列表，选出最可能包含答案的最多 2 个文档 ID，严格只返回 JSON 数组（例如 [1, 3]）；如果都不相关，返回 []。不要输出任何解释文字。',
            );
        } catch (Throwable) {
            return [];
        }

        if (! preg_match('/\[[\d,\s]*\]/', $routingResult['content'], $match)) {
            return [];
        }

        $decoded = json_decode($match[0], true);
        if (! is_array($decoded) || $decoded === []) {
            return [];
        }

        $validDocTitles = $approvedDocuments->pluck('title', 'id');
        $selectedIds = array_values(array_slice(array_unique(array_filter(
            array_map('intval', $decoded),
            static fn (int $id): bool => $validDocTitles->has($id),
        )), 0, 2));

        if ($selectedIds === []) {
            return [];
        }

        $chunks = KnowledgeChunk::query()
            ->whereIn('document_id', $selectedIds)
            ->orderBy('document_id')
            ->orderBy('chunk_index')
            ->limit(12)
            ->get(['id', 'document_id', 'content']);

        $fallbackScore = max($minConfidence, 0.55);

        return $chunks->map(fn (KnowledgeChunk $chunk): array => [
            'chunk_id' => $chunk->getKey(),
            'document_id' => (int) $chunk->document_id,
            'title' => (string) ($validDocTitles->get($chunk->document_id) ?? 'FAQ'),
            'content' => (string) $chunk->content,
            'score' => $fallbackScore,
        ])->all();
    }

    /**
     * Load up to 12 ordered chunks for the primary matched document so full multi-step guides
     * and trailing custom edits/links are included in the LLM context.
     *
     * @param  list<array{chunk_id: int, document_id?: int, title: string, content: string, score: float}>  $retrieved
     * @return list<array{chunk_id: int, document_id?: int, title: string, content: string, score: float}>
     */
    private function expandPrimaryDocumentChunks(array $retrieved, float $topScore): array
    {
        $primaryDocId = $retrieved[0]['document_id'] ?? null;
        if ($primaryDocId === null) {
            return array_slice($retrieved, 0, 5);
        }

        $primaryTitle = $retrieved[0]['title'];
        $docChunks = KnowledgeChunk::query()
            ->where('document_id', $primaryDocId)
            ->orderBy('chunk_index')
            ->limit(12)
            ->get(['id', 'document_id', 'content'])
            ->map(fn (KnowledgeChunk $chunk): array => [
                'chunk_id' => $chunk->getKey(),
                'document_id' => (int) $chunk->document_id,
                'title' => $primaryTitle,
                'content' => (string) $chunk->content,
                'score' => $topScore,
            ])
            ->all();

        return $docChunks !== [] ? $docChunks : array_slice($retrieved, 0, 5);
    }

    private function normalizeChinese(string $text): string
    {
        if ($text === '' || ! class_exists(Transliterator::class)) {
            return $text;
        }

        static $transliterator = null;
        static $initialized = false;

        if (! $initialized) {
            $transliterator = Transliterator::create('Traditional-Simplified');
            $initialized = true;
        }

        if ($transliterator === null) {
            return $text;
        }

        $converted = $transliterator->transliterate($text);

        return is_string($converted) ? $converted : $text;
    }

    /**
     * @return list<string>
     */
    private function tokenize(string $text): array
    {
        $lower = mb_strtolower($this->normalizeChinese($text));
        $tokens = [];

        if (preg_match_all('/[a-z0-9]{2,}/u', $lower, $asciiMatches)) {
            foreach ($asciiMatches[0] as $word) {
                $tokens[] = $word;
            }
        }

        if (preg_match_all('/[\x{4e00}-\x{9fff}]+/u', $lower, $cjkMatches)) {
            foreach ($cjkMatches[0] as $segment) {
                $len = mb_strlen($segment);
                if ($len <= 2) {
                    $tokens[] = $segment;
                } else {
                    for ($i = 0; $i < $len - 1; $i++) {
                        $tokens[] = mb_substr($segment, $i, 2);
                    }
                }
            }
        }

        return array_values(array_unique($tokens));
    }

    /**
     * @param  list<string>  $sources
     */
    private function logConversation(
        ?int $serverId,
        ?string $channelId,
        string $discordUserId,
        ?int $partnerId,
        string $question,
        string $answer,
        AiDecisionType $decisionType,
        float $confidence,
        array $sources,
        ?int $ticketId = null,
        ?string $modelUsed = null,
    ): AiConversation {
        return AiConversation::query()->create([
            'server_id' => $serverId,
            'channel_id' => $channelId,
            'discord_user_id' => $discordUserId,
            'partner_id' => $partnerId,
            'question' => $question,
            'answer' => $answer,
            'decision_type' => $decisionType,
            'confidence' => $confidence,
            'sources_json' => $sources,
            'escalated_ticket_id' => $ticketId,
            'model_used' => $modelUsed,
            'created_at' => now()->utc(),
        ]);
    }
}
