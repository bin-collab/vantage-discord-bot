<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BotEvent extends Model
{
    public const UPDATED_AT = null;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'guild_id',
        'event_type',
        'status',
        'latency_ms',
        'payload_json',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'latency_ms' => 'integer',
            'payload_json' => 'array',
            'created_at' => 'datetime',
        ];
    }
}
