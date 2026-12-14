<?php

return [
    'daily' => [
        'nav_label' => '每日运营指标',
        'model_label' => '每日指标',
        'plural_label' => '每日运营指标',
        'fields' => [
            'metric_date' => '日期',
            'dau' => 'DAU',
            'new_members' => '新增成员',
            'messages_count' => '消息量',
            'ai_questions_count' => 'AI 问答',
            'ai_escalated_count' => 'AI 转人工',
            'tickets_created_count' => '新增工单',
            'avg_first_response_minutes' => '平均首次回复(分)',
            'moderation_events_count' => '风控事件',
        ],
        'actions' => [
            'refresh_today' => '刷新今日指标',
        ],
        'notifications' => [
            'refreshed' => '已更新 :date 指标（DAU: :dau）',
        ],
    ],

    'monthly' => [
        'nav_label' => '月度运营报告',
        'model_label' => '月度报告',
        'plural_label' => '月度运营报告',
        'sections' => [
            'core_metrics' => '核心月度运营指标',
            'ai_webinar' => 'AI 支援与 Webinar 成效',
            'breakdown' => '热门 FAQ 与频道分布',
        ],
        'fields' => [
            'report_month' => '报告月份',
            'month_short' => '月份',
            'mau_full' => '月活跃成员 (MAU)',
            'mau' => 'MAU',
            'avg_dau' => '日均活跃 (Avg DAU)',
            'new_members' => '新增成员数',
            'messages_count' => '消息总量',
            'avg_first_response_full' => '平均首次回复 (分钟)',
            'avg_first_response_short' => '平均首次回复(分)',
            'avg_resolution_minutes' => '平均解决时长 (分钟)',
            'moderation_events_count' => '风控拦截事件',
            'ai_questions_full' => 'AI FAQ 问答量',
            'ai_questions_short' => 'AI 问答量',
            'ai_escalation_rate' => 'AI 转人工率',
            'webinars_count' => 'Webinar 场次',
            'webinar_registrations_count' => '报名人次',
            'webinar_attendances_count' => '实际出席人次',
            'webinar_attendance_rate' => '出席率',
            'webinar_attendance_rate_full' => 'Webinar 出席率',
            'top_faqs' => 'Top 命中 FAQ',
            'unresolved_questions' => '未命中待补充问题',
            'channel_breakdown' => '频道消息分布',
            'generated_at' => '生成时间',
            'month_input' => '统计月份 (YYYY-MM)',
        ],
        'actions' => [
            'export_csv' => '导出 CSV',
            'export_csv_excel' => '导出 CSV (Excel)',
            'export_markdown' => '导出报告 (Markdown)',
            'refresh_report' => '刷新最新数据',
            'generate_report' => '生成 / 刷新月度报告',
        ],
        'notifications' => [
            'generated' => '已生成 :month 月度运营报告（MAU: :mau）',
            'refreshed' => '月度报告数据已刷新',
        ],
    ],
];
