<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MonthlyReport extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'server_id',
        'report_month',
        'timezone',
        'mau',
        'avg_dau',
        'new_members',
        'messages_count',
        'avg_first_response_minutes',
        'avg_resolution_minutes',
        'ai_questions_count',
        'ai_escalation_rate',
        'webinars_count',
        'webinar_registrations_count',
        'webinar_attendances_count',
        'webinar_attendance_rate',
        'moderation_events_count',
        'top_faqs_json',
        'unresolved_questions_json',
        'channel_breakdown_json',
        'generated_by',
        'generated_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'mau' => 'integer',
            'avg_dau' => 'float',
            'new_members' => 'integer',
            'messages_count' => 'integer',
            'avg_first_response_minutes' => 'float',
            'avg_resolution_minutes' => 'float',
            'ai_questions_count' => 'integer',
            'ai_escalation_rate' => 'float',
            'webinars_count' => 'integer',
            'webinar_registrations_count' => 'integer',
            'webinar_attendances_count' => 'integer',
            'webinar_attendance_rate' => 'float',
            'moderation_events_count' => 'integer',
            'top_faqs_json' => 'array',
            'unresolved_questions_json' => 'array',
            'channel_breakdown_json' => 'array',
            'generated_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<DiscordServer, $this>
     */
    public function server(): BelongsTo
    {
        return $this->belongsTo(DiscordServer::class, 'server_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function generator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generated_by');
    }
}
