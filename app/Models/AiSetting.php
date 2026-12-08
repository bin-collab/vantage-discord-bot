<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiSetting extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'key',
        'provider_name',
        'base_url',
        'api_key_encrypted',
        'model',
        'system_prompt',
        'faq_guard_rules',
        'is_enabled',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'api_key_encrypted',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'api_key_encrypted' => 'encrypted',
            'faq_guard_rules' => 'array',
            'is_enabled' => 'boolean',
        ];
    }
}
