<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PartnerLevel extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'code',
        'description',
        'sort_order',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<LevelRoleMapping, $this>
     */
    public function roleMappings(): HasMany
    {
        return $this->hasMany(LevelRoleMapping::class);
    }

    /**
     * @return HasMany<ChannelAccessRule, $this>
     */
    public function channelAccessRules(): HasMany
    {
        return $this->hasMany(ChannelAccessRule::class);
    }

    /**
     * @return HasMany<Partner, $this>
     */
    public function partners(): HasMany
    {
        return $this->hasMany(Partner::class);
    }
}
