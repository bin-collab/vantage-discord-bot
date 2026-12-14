<?php

return [
    'daily' => [
        'nav_label' => 'Daily Metrics',
        'model_label' => 'Daily Metric',
        'plural_label' => 'Daily Operational Metrics',
        'fields' => [
            'metric_date' => 'Date',
            'dau' => 'DAU',
            'new_members' => 'New Members',
            'messages_count' => 'Messages',
            'ai_questions_count' => 'AI Q&A',
            'ai_escalated_count' => 'AI Escalated',
            'tickets_created_count' => 'New Tickets',
            'avg_first_response_minutes' => 'Avg First Reply (min)',
            'moderation_events_count' => 'Moderation Events',
        ],
        'actions' => [
            'refresh_today' => 'Refresh Today\'s Metrics',
        ],
        'notifications' => [
            'refreshed' => 'Updated metrics for :date (DAU: :dau)',
        ],
    ],

    'monthly' => [
        'nav_label' => 'Monthly Reports',
        'model_label' => 'Monthly Report',
        'plural_label' => 'Monthly Operational Reports',
        'sections' => [
            'core_metrics' => 'Core Monthly Operational Metrics',
            'ai_webinar' => 'AI Support & Webinar Performance',
            'breakdown' => 'Top FAQs & Channel Breakdown',
        ],
        'fields' => [
            'report_month' => 'Report Month',
            'month_short' => 'Month',
            'mau_full' => 'Monthly Active Users (MAU)',
            'mau' => 'MAU',
            'avg_dau' => 'Average DAU',
            'new_members' => 'New Members',
            'messages_count' => 'Total Messages',
            'avg_first_response_full' => 'Avg First Response (min)',
            'avg_first_response_short' => 'Avg First Reply (min)',
            'avg_resolution_minutes' => 'Avg Resolution Time (min)',
            'moderation_events_count' => 'Moderation Blocks',
            'ai_questions_full' => 'AI FAQ Queries',
            'ai_questions_short' => 'AI Queries',
            'ai_escalation_rate' => 'AI Escalation Rate',
            'webinars_count' => 'Webinars Held',
            'webinar_registrations_count' => 'Registrations',
            'webinar_attendances_count' => 'Attendees',
            'webinar_attendance_rate' => 'Attendance Rate',
            'webinar_attendance_rate_full' => 'Webinar Attendance Rate',
            'top_faqs' => 'Top Matched FAQs',
            'unresolved_questions' => 'Unresolved Questions',
            'channel_breakdown' => 'Channel Message Breakdown',
            'generated_at' => 'Generated At',
            'month_input' => 'Report Month (YYYY-MM)',
        ],
        'actions' => [
            'export_csv' => 'Export CSV',
            'export_csv_excel' => 'Export CSV (Excel)',
            'export_markdown' => 'Export Report (Markdown)',
            'refresh_report' => 'Refresh Latest Data',
            'generate_report' => 'Generate / Refresh Monthly Report',
        ],
        'notifications' => [
            'generated' => 'Generated monthly report for :month (MAU: :mau)',
            'refreshed' => 'Monthly report data refreshed',
        ],
    ],
];
