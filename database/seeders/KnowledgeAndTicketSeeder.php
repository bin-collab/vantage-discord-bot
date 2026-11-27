<?php

namespace Database\Seeders;

use App\Enums\TicketPriority;
use App\Models\AiSetting;
use App\Models\KnowledgeBase;
use App\Models\KnowledgeDocument;
use App\Models\TicketCategory;
use App\Services\AI\DocumentChunkerService;
use Illuminate\Database\Seeder;

class KnowledgeAndTicketSeeder extends Seeder
{
    /**
     * Seed ticket categories, default AI setting, and approved FAQ documents.
     */
    public function run(): void
    {
        $categories = [
            ['code' => 'general_support', 'name' => 'General Support', 'default_priority' => TicketPriority::Normal, 'is_compliance_only' => false, 'sla_first_response_minutes' => 120],
            ['code' => 'account', 'name' => 'Account', 'default_priority' => TicketPriority::High, 'is_compliance_only' => false, 'sla_first_response_minutes' => 60],
            ['code' => 'deposit_withdrawal', 'name' => 'Deposit & Withdrawal', 'default_priority' => TicketPriority::High, 'is_compliance_only' => false, 'sla_first_response_minutes' => 60],
            ['code' => 'platform', 'name' => 'Platform', 'default_priority' => TicketPriority::Normal, 'is_compliance_only' => false, 'sla_first_response_minutes' => 120],
            ['code' => 'verification', 'name' => 'Verification', 'default_priority' => TicketPriority::Normal, 'is_compliance_only' => false, 'sla_first_response_minutes' => 120],
            ['code' => 'compliance', 'name' => 'Compliance', 'default_priority' => TicketPriority::Urgent, 'is_compliance_only' => true, 'sla_first_response_minutes' => 30],
            ['code' => 'technical', 'name' => 'Technical', 'default_priority' => TicketPriority::Normal, 'is_compliance_only' => false, 'sla_first_response_minutes' => 120],
            ['code' => 'other', 'name' => 'Other', 'default_priority' => TicketPriority::Low, 'is_compliance_only' => false, 'sla_first_response_minutes' => 240],
        ];

        foreach ($categories as $category) {
            TicketCategory::query()->updateOrCreate(
                ['code' => $category['code']],
                [
                    'name' => $category['name'],
                    'default_priority' => $category['default_priority'],
                    'is_compliance_only' => $category['is_compliance_only'],
                    'sla_first_response_minutes' => $category['sla_first_response_minutes'],
                    'is_active' => true,
                ],
            );
        }

        AiSetting::query()->firstOrCreate(
            ['key' => 'default'],
            [
                'provider_name' => 'OpenLux OpenAI Compatible',
                'base_url' => (string) config('ai.base_url', 'https://api.openlux.ai'),
                'model' => (string) config('ai.model', 'gpt-5.4-mini'),
                'system_prompt' => '你是 Vantage 合作伙伴社群的官方运营 FAQ 助理。你必须严格仅依据提供的已批准内部知识库内容回答合作伙伴问题；严禁提供任何交易建议、买卖点位、市场预测、仓位建议或收益保证；涉及具体账户、出入金、KYC 验证或合规投诉的问题必须引导转人工工单处理。',
                'is_enabled' => true,
            ],
        );

        $kb = KnowledgeBase::query()->updateOrCreate(
            ['code' => 'vantage_partner_faq'],
            [
                'name' => 'Vantage 合作伙伴运营知识库',
                'description' => '包含合作伙伴等级权益、返佣结算规则、推广素材与社群支援流程的官方 FAQ。',
                'is_active' => true,
            ],
        );

        $docs = [
            [
                'title' => '合作伙伴返佣结算周期说明',
                'content' => "Vantage 合作伙伴（IB / Affiliate）的返佣通常按照平台既定结算周期自动核算至您的代理后台账户。\n\n常见结算频率包括日结或周结（具体以您签署的合作协议为准）。您可在合作伙伴后台的「佣金报表」查看实时交易量与已结算明细；如发现结算金额异常，请创建 Account 工单由专属商务经理核对。",
            ],
            [
                'title' => '官方营销素材获取与品牌规范',
                'content' => "Gold 与 VIP 等级的合作伙伴可直接访问 Discord 的营销素材频道获取最新多语言 Banner、着陆页模板与合规宣传文案。\n\n使用品牌素材时请遵守以下规范：严禁擅自修改官方 Logo 比例、严禁使用「保本」「稳赚」「无风险高收益」等违规承诺话术，亦不可在社群内推广其他竞争券商。",
            ],
            [
                'title' => '合作伙伴等级晋升与社群验证指引',
                'content' => "合作伙伴社群分为 Bronze、Silver、Gold、VIP 四个等级。新加入成员默认处于待验证状态，可在 Discord 使用 /verify 或提交商务对接信息完成身份核验。\n\n当您的合作业绩达到晋升标准后，管理后台将自动更新您的合作伙伴等级并同步对应 Discord 身份组，从而解锁 Webinar 频道或 VIP 专属交流区权限。",
            ],
        ];

        $chunker = app(DocumentChunkerService::class);
        foreach ($docs as $item) {
            $doc = KnowledgeDocument::query()->updateOrCreate(
                ['knowledge_base_id' => $kb->getKey(), 'title' => $item['title']],
                [
                    'file_type' => 'manual',
                    'raw_content' => $item['content'],
                    'is_approved' => true,
                ],
            );

            if ($doc->chunks()->doesntExist()) {
                $chunker->indexDocument($doc);
            }
        }
    }
}
