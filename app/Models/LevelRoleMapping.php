<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LevelRoleMapping extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'server_id',
        'partner_level_id',
        'discord_role_id',
        'is_primary',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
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
     * @return BelongsTo<PartnerLevel, $this>
     */
    public function partnerLevel(): BelongsTo
    {
        return $this->belongsTo(PartnerLevel::class);
    }

    /**
     * @return BelongsTo<DiscordRole, $this>
     */
    public function discordRole(): BelongsTo
    {
        return $this->belongsTo(DiscordRole::class);
    }
}
