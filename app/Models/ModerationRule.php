<?php

namespace App\Models;

use App\Enums\ModerationRiskLevel;
use App\Services\Moderation\ModerationService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ModerationRule extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'rule_type',
        'description',
        'conditions_json',
        'actions_json',
        'risk_level',
        'priority',
        'is_enabled',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rule_type' => 'string',
            'risk_level' => ModerationRiskLevel::class,
            'conditions_json' => 'array',
            'actions_json' => 'array',
            'priority' => 'integer',
            'is_enabled' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn () => ModerationService::clearCache());
        static::deleted(fn () => ModerationService::clearCache());
    }

    /**
     * @return BelongsTo<ModerationRuleType, $this>
     */
    public function ruleTypeRecord(): BelongsTo
    {
        return $this->belongsTo(ModerationRuleType::class, 'rule_type', 'code');
    }

    /**
     * @return HasMany<ModerationKeyword, $this>
     */
    public function keywords(): HasMany
    {
        return $this->hasMany(ModerationKeyword::class, 'rule_id');
    }

    /**
     * @return HasMany<ModerationEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(ModerationEvent::class, 'rule_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
