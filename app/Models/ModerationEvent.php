<?php

namespace App\Models;

use App\Enums\ModerationReviewStatus;
use App\Enums\ModerationRiskLevel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ModerationEvent extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'server_id',
        'channel_id',
        'discord_user_id',
        'username',
        'discord_message_id',
        'rule_id',
        'matched_content',
        'matched_terms_json',
        'risk_level',
        'action_taken',
        'review_status',
        'review_notes',
        'reviewed_by',
        'reviewed_at',
        'compliance_notified_at',
        'expires_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'matched_terms_json' => 'array',
            'risk_level' => ModerationRiskLevel::class,
            'review_status' => ModerationReviewStatus::class,
            'reviewed_at' => 'datetime',
            'compliance_notified_at' => 'datetime',
            'expires_at' => 'datetime',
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
     * @return BelongsTo<ModerationRule, $this>
     */
    public function rule(): BelongsTo
    {
        return $this->belongsTo(ModerationRule::class, 'rule_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
