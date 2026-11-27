<?php

namespace App\Models;

use App\Enums\ChannelAccessMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChannelAccessRule extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'discord_channel_id',
        'partner_level_id',
        'access_mode',
        'sync_status',
        'last_synced_at',
        'last_error',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'access_mode' => ChannelAccessMode::class,
            'last_synced_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<DiscordChannel, $this>
     */
    public function channel(): BelongsTo
    {
        return $this->belongsTo(DiscordChannel::class, 'discord_channel_id');
    }

    /**
     * @return BelongsTo<PartnerLevel, $this>
     */
    public function partnerLevel(): BelongsTo
    {
        return $this->belongsTo(PartnerLevel::class);
    }
}
