<?php

return [
    'user' => [
        'nav_label' => 'Staff Accounts',
        'model_label' => 'Staff Member',
        'plural_label' => 'Staff Accounts',
        'sections' => [
            'profile' => 'Profile & Security Status',
            'roles' => 'Role Assignment',
        ],
        'fields' => [
            'name' => 'Name',
            'email' => 'Email',
            'discord_user_id' => 'Bound Discord User ID',
            'discord_user_id_help' => 'Once bound, this staff member can reply directly inside private Discord ticket threads and sync back to the admin panel.',
            'discord_id_short' => 'Discord ID',
            'unbound' => 'Unbound',
            'password' => 'Password',
            'is_active' => 'Active Account',
            'is_active_help' => 'Disabling immediately blocks this staff member from signing in.',
            'is_active_filter' => 'Account Active',
            'status' => 'Status',
            'roles' => 'Assigned Roles',
            'roles_short' => 'Roles',
            'roles_help_owner' => 'The Owner role can only be assigned by an existing Owner.',
            'roles_help_staff' => 'Assign one or more roles to this staff member.',
            'last_login_at' => 'Last Login',
            'never_logged_in' => 'Never logged in',
        ],
        'validation' => [
            'cannot_delegate_role' => 'You are not permitted to assign a role beyond your own permissions.',
        ],
    ],

    'role' => [
        'nav_label' => 'Roles & Permissions',
        'model_label' => 'Role',
        'plural_label' => 'Roles & Permissions',
        'sections' => [
            'info' => 'Role Details',
            'permissions' => 'Permissions (Grouped by Module)',
            'permissions_desc_owner' => 'Grouped by View / Manage per module with bulk toggle; the system Owner role is protected.',
            'permissions_desc_staff' => 'Grouped by View / Manage per module with bulk toggle.',
        ],
        'fields' => [
            'name' => 'Role Name',
            'slug' => 'Role Slug',
            'slug_short' => 'Slug',
            'description' => 'Description',
            'is_system' => 'System Built-in',
            'permissions_count' => 'Permissions',
            'users_count' => 'Staff',
        ],
        'actions' => [
            'select_all_module' => 'Select All in Module',
            'deselect_all_module' => 'Deselect All',
            'delete_heading' => 'Delete Role',
            'delete_description' => 'This cannot be undone; only roles with no assigned staff members can be deleted.',
        ],
        'notifications' => [
            'cannot_delete_title' => 'Cannot Delete Role',
            'cannot_delete_body' => 'This role is still assigned to staff members. Reassign them under Staff Accounts before deleting.',
        ],
        'modules' => [
            'overview' => [
                'label' => 'Overview & Bot Sync',
                'description' => 'Dashboard KPI cards and real-time Discord sync controls',
            ],
            'partners' => [
                'label' => 'Member Management',
                'description' => 'Partner profiles, levels, and Discord role mappings',
            ],
            'channels' => [
                'label' => 'Community & Channels',
                'description' => 'Channel mirrors and permission overwrite deployment',
            ],
            'moderation' => [
                'label' => 'Risk & Compliance',
                'description' => 'Moderation rules, manual review, and high-risk compliance isolation',
            ],
            'ai' => [
                'label' => 'AI Assistant & FAQ',
                'description' => 'Internal knowledge base, AI model settings, and Q&A logs',
            ],
            'tickets' => [
                'label' => 'Ticket Management',
                'description' => 'Support ticket triage, assignment, and Discord thread replies',
            ],
            'content' => [
                'label' => 'Content & Events',
                'description' => 'Scheduled announcements, welcome messages, and webinars',
            ],
            'analytics' => [
                'label' => 'Analytics & Reports',
                'description' => 'Daily activity metrics, monthly reports, and exports',
            ],
            'security' => [
                'label' => 'System & Security Audit',
                'description' => 'Staff accounts, role permission matrix, and immutable audit logs',
            ],
        ],
    ],

    'audit' => [
        'nav_label' => 'Security Audit Logs',
        'model_label' => 'Audit Log',
        'plural_label' => 'Security Audit Logs',
        'sections' => [
            'summary' => 'Action Summary',
            'snapshot' => 'Change Snapshot',
        ],
        'fields' => [
            'created_at' => 'Time',
            'actor_type' => 'Actor Type',
            'type_short' => 'Type',
            'actor_name' => 'Actor',
            'action' => 'Action',
            'result' => 'Result',
            'ip_address' => 'IP Address',
            'ip_short' => 'IP',
            'resource_type' => 'Resource Type',
            'resource_short' => 'Resource',
            'resource_id' => 'Resource ID',
            'user_agent' => 'User-Agent',
            'before_json' => 'Before',
            'after_json' => 'After',
        ],
        'results' => [
            'success' => 'Success',
            'failure' => 'Failure',
        ],
        'actor_types' => [
            'user' => 'Staff',
            'bot' => 'Discord Bot',
            'system' => 'System',
        ],
    ],
];
