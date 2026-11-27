<?php

namespace App\Models;

use App\Enums\AiDecisionType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiConversation extends Model
{
    public const UPDATED_AT = null;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'server_id',
        'channel_id',
        'discord_user_id',
        'partner_id',
        'question',
        'answer',
        'decision_type',
        'confidence',
        'sources_json',
        'escalated_ticket_id',
        'feedback_rating',
        'model_used',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'decision_type' => AiDecisionType::class,
            'confidence' => 'float',
            'sources_json' => 'array',
            'escalated_ticket_id' => 'integer',
            'feedback_rating' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Partner, $this>
     */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    /**
     * @return BelongsTo<Ticket, $this>
     */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class, 'escalated_ticket_id');
    }
}
