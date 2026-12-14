<?php

return [
    'user' => [
        'nav_label' => '员工账号',
        'model_label' => '员工',
        'plural_label' => '员工账号',
        'sections' => [
            'profile' => '基本资料与安全状态',
            'roles' => '角色权限分配',
        ],
        'fields' => [
            'name' => '姓名',
            'email' => '邮箱',
            'discord_user_id' => '绑定 Discord User ID',
            'discord_user_id_help' => '绑定后，该员工可直接在 Discord 工单私有线程内回复并同步回后台。',
            'discord_id_short' => 'Discord ID',
            'unbound' => '未绑定',
            'password' => '密码',
            'is_active' => '启用账号',
            'is_active_help' => '禁用后该员工将立即无法登录管理后台。',
            'is_active_filter' => '账号启用状态',
            'status' => '状态',
            'roles' => '所属角色',
            'roles_short' => '角色',
            'roles_help_owner' => 'Owner 最高权限角色仅允许现有 Owner 分配。',
            'roles_help_staff' => '可为员工分配一个或多个工作角色。',
            'last_login_at' => '最近登录',
            'never_logged_in' => '尚未登录',
        ],
        'validation' => [
            'cannot_delegate_role' => '无权分配超出自身权限范围的角色。',
        ],
    ],

    'role' => [
        'nav_label' => '角色与权限',
        'model_label' => '角色',
        'plural_label' => '角色与权限',
        'sections' => [
            'info' => '角色信息',
            'permissions' => '权限分配（按功能模块分组）',
            'permissions_desc_owner' => '各模块按「查看 / 管理」顺序分组，可按模块一键全选；系统最高权限角色 Owner 受锁定保护。',
            'permissions_desc_staff' => '各模块按「查看 / 管理」顺序分组，可按模块一键全选。',
        ],
        'fields' => [
            'name' => '角色名称',
            'slug' => '角色标识',
            'slug_short' => '标识',
            'description' => '职责说明',
            'is_system' => '系统内置',
            'permissions_count' => '权限数',
            'users_count' => '员工数',
        ],
        'actions' => [
            'select_all_module' => '全选本模块',
            'deselect_all_module' => '取消全选',
            'delete_heading' => '删除角色',
            'delete_description' => '删除后不可恢复；仅可删除当前未绑定任何员工的角色。',
        ],
        'notifications' => [
            'cannot_delete_title' => '无法删除角色',
            'cannot_delete_body' => '该角色下仍有绑定员工，请先在「员工账号」中调整相关员工的角色后再删除。',
        ],
        'modules' => [
            'overview' => [
                'label' => '运营总览与 Bot 同步',
                'description' => '首页运营卡片与 Discord 实时同步管控',
            ],
            'partners' => [
                'label' => '成员管理',
                'description' => '伙伴成员档案、等级与身份组映射',
            ],
            'channels' => [
                'label' => '社群与频道管理',
                'description' => '频道结构镜像与访问权限下发',
            ],
            'moderation' => [
                'label' => '风控与合规管理',
                'description' => '风控拦截规则、人工复核与高风险合规案件隔离',
            ],
            'ai' => [
                'label' => 'AI 助理与 FAQ',
                'description' => '内部知识库维护、AI 模型配置与问答记录',
            ],
            'tickets' => [
                'label' => '工单管理',
                'description' => '客服工单处理、分配与 Discord 线程回复',
            ],
            'content' => [
                'label' => '内容与活动运营',
                'description' => '消息模板、定时公告排程与 Webinar 研讨会',
            ],
            'analytics' => [
                'label' => '数据报表',
                'description' => '每日活跃明细、月度运营报告与文件导出',
            ],
            'security' => [
                'label' => '系统设置与安全审计',
                'description' => '员工账号管理、角色权限矩阵与不可篡改审计日志',
            ],
        ],
    ],

    'audit' => [
        'nav_label' => '安全审计日志',
        'model_label' => '审计日志',
        'plural_label' => '安全审计日志',
        'sections' => [
            'summary' => '操作摘要',
            'snapshot' => '变更数据快照',
        ],
        'fields' => [
            'created_at' => '时间',
            'actor_type' => '操作者类型',
            'type_short' => '类型',
            'actor_name' => '操作者',
            'action' => '动作',
            'result' => '结果',
            'ip_address' => 'IP 地址',
            'ip_short' => 'IP',
            'resource_type' => '目标资源类型',
            'resource_short' => '资源',
            'resource_id' => '目标资源 ID',
            'user_agent' => 'User-Agent',
            'before_json' => '变更前 (Before)',
            'after_json' => '变更后 (After)',
        ],
        'results' => [
            'success' => '成功',
            'failure' => '失败',
        ],
        'actor_types' => [
            'user' => '员工',
            'bot' => 'Discord Bot',
            'system' => '系统',
        ],
    ],
];
