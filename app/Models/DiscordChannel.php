<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DiscordChannel extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'server_id',
        'channel_id',
        'parent_id',
        'name',
        'channel_type',
        'topic',
        'position',
        'is_active',
        'synced_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'is_active' => 'boolean',
            'synced_at' => 'datetime',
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
     * @return BelongsTo<DiscordChannel, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id', 'channel_id');
    }

    /**
     * @return HasMany<ChannelAccessRule, $this>
     */
    public function accessRules(): HasMany
    {
        return $this->hasMany(ChannelAccessRule::class, 'discord_channel_id');
    }
}
