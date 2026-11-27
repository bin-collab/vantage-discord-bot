<?php

return [
    'guild_id' => env('DISCORD_GUILD_ID'),
    'compliance_channel_id' => env('DISCORD_COMPLIANCE_CHANNEL_ID'),

    'internal_api' => [
        'secret' => env('DISCORD_INTERNAL_API_SECRET', ''),
        'timestamp_tolerance_seconds' => (int) env('DISCORD_INTERNAL_API_TIMESTAMP_TOLERANCE', 300),
    ],

    'bot' => [
        'control_url' => env('DISCORD_BOT_CONTROL_URL', 'http://127.0.0.1:3100'),
        'heartbeat_timeout_seconds' => (int) env('DISCORD_BOT_HEARTBEAT_TIMEOUT', 90),
    ],
];
