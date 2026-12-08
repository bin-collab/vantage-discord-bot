<?php

namespace App\Models;

use App\Services\Moderation\ModerationService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ModerationKeyword extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'rule_id',
        'category',
        'keyword',
        'match_type',
        'warning_message',
        'is_enabled',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn () => ModerationService::clearCache());
        static::deleted(fn () => ModerationService::clearCache());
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
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
