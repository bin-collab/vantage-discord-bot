<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScheduledMessageTarget extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'scheduled_message_id',
        'discord_channel_id',
        'delivery_status',
        'discord_message_id',
        'error_message',
        'delivered_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'delivered_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<ScheduledMessage, $this>
     */
    public function scheduledMessage(): BelongsTo
    {
        return $this->belongsTo(ScheduledMessage::class);
    }

    /**
     * @return BelongsTo<DiscordChannel, $this>
     */
    public function channel(): BelongsTo
    {
        return $this->belongsTo(DiscordChannel::class, 'discord_channel_id');
    }
}
