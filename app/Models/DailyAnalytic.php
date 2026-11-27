<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DailyAnalytic extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'server_id',
        'metric_date',
        'dau',
        'new_members',
        'messages_count',
        'ai_questions_count',
        'ai_escalated_count',
        'tickets_created_count',
        'avg_first_response_minutes',
        'moderation_events_count',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'metric_date' => 'date',
            'dau' => 'integer',
            'new_members' => 'integer',
            'messages_count' => 'integer',
            'ai_questions_count' => 'integer',
            'ai_escalated_count' => 'integer',
            'tickets_created_count' => 'integer',
            'avg_first_response_minutes' => 'float',
            'moderation_events_count' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<DiscordServer, $this>
     */
    public function server(): BelongsTo
    {
        return $this->belongsTo(DiscordServer::class, 'server_id');
    }
}
