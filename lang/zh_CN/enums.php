<?php

return [
    'ai_decision_type' => [
        'answered' => '知识库已回答',
        'refused_investment_advice' => '拦截：禁止投资/交易建议',
        'escalated_account_issue' => '转人工：账户/合规问题',
        'escalated_low_confidence' => '转人工：低置信度/无匹配',
        'error' => '模型调用异常',
    ],

    'channel_access_mode' => [
        'none' => '无权限 (隐藏)',
        'read' => '仅查看 (只读)',
        'read_write' => '查看并发言 (读写)',
    ],

    'member_status' => [
        'active' => '正常',
        'suspended' => '限制中',
        'banned' => '已封禁',
        'left' => '已退出',
    ],

    'moderation_review_status' => [
        'pending' => '待复核',
        'confirmed' => '已确认违规',
        'false_positive' => '误报撤销',
        'escalated' => '已升级合规',
    ],

    'moderation_risk_level' => [
        'low' => '低风险',
        'medium' => '中风险',
        'high' => '高风险',
        'critical' => '严重风险',
    ],

    'moderation_rule_type' => [
        'competitor_broker' => '竞争券商推广',
        'scam_phishing' => '诈骗与钓鱼链接',
        'impersonation' => '假冒官方客服',
        'spam_flood' => '刷屏与重复消息',
        'sensitive_keyword' => '敏感与违禁词',
    ],

    'scheduled_message_status' => [
        'draft' => '草稿',
        'scheduled' => '已排程',
        'sending' => '发送中',
        'sent' => '已发送',
        'failed' => '发送失败',
        'cancelled' => '已取消',
    ],

    'staff_role' => [
        'label' => [
            'owner' => '最高管理员 (Owner)',
            'admin' => '系统管理员 (Admin)',
            'moderator' => '社群审核员 (Moderator)',
            'support' => '客服支援专员 (Support)',
            'marketing' => '市场运营 (Marketing)',
            'analyst' => '数据分析师 (Analyst)',
            'compliance' => '合规专员 (Compliance)',
        ],
        'description' => [
            'owner' => '最高权限，由项目方掌握，禁止外部员工修改或移除。',
            'admin' => '负责日常系统配置、业务运营管理与后台员工账号分配。',
            'moderator' => '负责社群审核、违规处理与成员发送限制。',
            'support' => '负责内部 FAQ 维护、工单处理与人工回复。',
            'marketing' => '负责内容排程、公告发布与网络研讨会运营。',
            'analyst' => '只读访问运营统计与月度数据报表。',
            'compliance' => '受控访问合规案件、违规证据与升级工单。',
        ],
    ],

    'ticket_priority' => [
        'low' => '低',
        'normal' => '普通',
        'high' => '高',
        'urgent' => '紧急',
    ],

    'ticket_status' => [
        'new' => '新建 (NEW)',
        'assigned' => '已分配 (ASSIGNED)',
        'in_progress' => '处理中 (IN_PROGRESS)',
        'waiting_partner' => '等待伙伴回复',
        'waiting_internal' => '等待内部协查',
        'resolved' => '已解决 (RESOLVED)',
        'closed' => '已关闭 (CLOSED)',
    ],

    'verification_status' => [
        'unverified' => '未验证',
        'pending' => '待审核',
        'verified' => '已验证',
        'rejected' => '已驳回',
    ],

    'webinar_status' => [
        'draft' => '草稿',
        'scheduled' => '已排程',
        'live' => '进行中',
        'completed' => '已结束 (含回顾)',
        'cancelled' => '已取消',
    ],
];
