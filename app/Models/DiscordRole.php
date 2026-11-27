<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DiscordRole extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'server_id',
        'role_id',
        'name',
        'color',
        'position',
        'is_managed',
        'is_active',
        'synced_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'color' => 'integer',
            'position' => 'integer',
            'is_managed' => 'boolean',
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
     * @return HasMany<LevelRoleMapping, $this>
     */
    public function levelMappings(): HasMany
    {
        return $this->hasMany(LevelRoleMapping::class, 'discord_role_id');
    }
}
