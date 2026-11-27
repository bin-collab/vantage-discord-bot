<?php

namespace Database\Seeders;

use App\Models\PartnerLevel;
use Illuminate\Database\Seeder;

class PartnerLevelSeeder extends Seeder
{
    /**
     * Seed default partner tiers matching SDD section 4.3.
     */
    public function run(): void
    {
        $levels = [
            ['code' => 'bronze', 'name' => 'Bronze', 'description' => '基础合作伙伴等级，可访问公告、交流与支援区。', 'sort_order' => 10],
            ['code' => 'silver', 'name' => 'Silver', 'description' => '白银合作伙伴等级，额外开放 Webinar 频道只读权限。', 'sort_order' => 20],
            ['code' => 'gold', 'name' => 'Gold', 'description' => '黄金合作伙伴等级，额外开放营销素材频道权限。', 'sort_order' => 30],
            ['code' => 'vip', 'name' => 'VIP', 'description' => '最高合作伙伴等级，开放 VIP 专属交流区与全部资源。', 'sort_order' => 40],
        ];

        foreach ($levels as $level) {
            PartnerLevel::query()->updateOrCreate(
                ['code' => $level['code']],
                [
                    'name' => $level['name'],
                    'description' => $level['description'],
                    'sort_order' => $level['sort_order'],
                    'is_active' => true,
                ],
            );
        }
    }
}
