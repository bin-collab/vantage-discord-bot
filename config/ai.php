<?php

return [
    'base_url' => env('AI_BASE_URL', 'https://api.openlux.ai'),
    'api_key' => env('AI_API_KEY', ''),
    'model' => env('AI_MODEL', 'gpt-5.4-mini'),
    'timeout' => (int) env('AI_TIMEOUT', 30),
    'min_confidence' => (float) env('AI_MIN_CONFIDENCE', 0.25),
];
