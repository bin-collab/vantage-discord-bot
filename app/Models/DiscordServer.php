<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DiscordServer extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'guild_id',
        'name',
        'icon_hash',
        'member_count',
        'compliance_channel_id',
        'is_active',
        'last_synced_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'member_count' => 'integer',
            'is_active' => 'boolean',
            'last_synced_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<DiscordChannel, $this>
     */
    public function channels(): HasMany
    {
        return $this->hasMany(DiscordChannel::class, 'server_id');
    }

    /**
     * @return HasMany<DiscordRole, $this>
     */
    public function roles(): HasMany
    {
        return $this->hasMany(DiscordRole::class, 'server_id');
    }

    /**
     * @return HasMany<Partner, $this>
     */
    public function partners(): HasMany
    {
        return $this->hasMany(Partner::class, 'server_id');
    }
}
