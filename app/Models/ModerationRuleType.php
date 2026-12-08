<?php

namespace App\Models;

use App\Services\Moderation\ModerationService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class ModerationRuleType extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'code',
        'name',
        'color',
        'warning_message',
        'is_active',
    ];

    protected static function booted(): void
    {
        static::creating(function (ModerationRuleType $ruleType): void {
            if (blank($ruleType->code)) {
                $base = Str::slug((string) $ruleType->name, '_');
                $ruleType->code = $base !== '' && ! static::query()->where('code', $base)->exists()
                    ? Str::limit($base, 64, '')
                    : 'type_'.Str::lower(Str::random(8));
            }
        });
        static::saved(fn () => ModerationService::clearCache());
        static::deleted(fn () => ModerationService::clearCache());
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<ModerationRule, $this>
     */
    public function rules(): HasMany
    {
        return $this->hasMany(ModerationRule::class, 'rule_type', 'code');
    }
}
