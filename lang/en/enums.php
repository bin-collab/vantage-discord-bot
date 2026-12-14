<?php

return [
    'ai_decision_type' => [
        'answered' => 'Answered via KB',
        'refused_investment_advice' => 'Blocked: Investment / Trading Advice',
        'escalated_account_issue' => 'Escalated: Account / Compliance',
        'escalated_low_confidence' => 'Escalated: Low Confidence / No Match',
        'error' => 'Model Error',
    ],

    'channel_access_mode' => [
        'none' => 'No Access (Hidden)',
        'read' => 'Read Only',
        'read_write' => 'Read & Write',
    ],

    'member_status' => [
        'active' => 'Active',
        'suspended' => 'Suspended',
        'banned' => 'Banned',
        'left' => 'Left',
    ],

    'moderation_review_status' => [
        'pending' => 'Pending Review',
        'confirmed' => 'Confirmed Violation',
        'false_positive' => 'False Positive',
        'escalated' => 'Escalated to Compliance',
    ],

    'moderation_risk_level' => [
        'low' => 'Low Risk',
        'medium' => 'Medium Risk',
        'high' => 'High Risk',
        'critical' => 'Critical Risk',
    ],

    'moderation_rule_type' => [
        'competitor_broker' => 'Competitor Broker Promotion',
        'scam_phishing' => 'Scam & Phishing Links',
        'impersonation' => 'Staff Impersonation',
        'spam_flood' => 'Spam & Flood Messages',
        'sensitive_keyword' => 'Sensitive & Prohibited Words',
    ],

    'scheduled_message_status' => [
        'draft' => 'Draft',
        'scheduled' => 'Scheduled',
        'sending' => 'Sending',
        'sent' => 'Sent',
        'failed' => 'Failed',
        'cancelled' => 'Cancelled',
    ],

    'staff_role' => [
        'label' => [
            'owner' => 'Owner',
            'admin' => 'Administrator (Admin)',
            'moderator' => 'Community Moderator',
            'support' => 'Support Specialist',
            'marketing' => 'Marketing Operations',
            'analyst' => 'Data Analyst',
            'compliance' => 'Compliance Officer',
        ],
        'description' => [
            'owner' => 'Highest privilege reserved for the project owner; cannot be modified or removed by staff.',
            'admin' => 'Manages daily system settings, operations, and staff accounts.',
            'moderator' => 'Manages community moderation, violations, and member restrictions.',
            'support' => 'Manages internal FAQs, tickets, and human replies.',
            'marketing' => 'Manages scheduled announcements and webinar operations.',
            'analyst' => 'Read-only access to operational analytics and monthly reports.',
            'compliance' => 'Controlled access to compliance cases, violation evidence, and escalated tickets.',
        ],
    ],

    'ticket_priority' => [
        'low' => 'Low',
        'normal' => 'Normal',
        'high' => 'High',
        'urgent' => 'Urgent',
    ],

    'ticket_status' => [
        'new' => 'New',
        'assigned' => 'Assigned',
        'in_progress' => 'In Progress',
        'waiting_partner' => 'Waiting on Partner',
        'waiting_internal' => 'Waiting on Internal',
        'resolved' => 'Resolved',
        'closed' => 'Closed',
    ],

    'verification_status' => [
        'unverified' => 'Unverified',
        'pending' => 'Pending',
        'verified' => 'Verified',
        'rejected' => 'Rejected',
    ],

    'webinar_status' => [
        'draft' => 'Draft',
        'scheduled' => 'Scheduled',
        'live' => 'Live',
        'completed' => 'Completed (With Replay)',
        'cancelled' => 'Cancelled',
    ],
];
