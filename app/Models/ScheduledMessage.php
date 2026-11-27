<?php

namespace App\Models;

use App\Enums\ScheduledMessageStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ScheduledMessage extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'server_id',
        'template_id',
        'title',
        'content',
        'embed_json',
        'should_pin',
        'unpin_previous',
        'scheduled_at',
        'status',
        'sent_at',
        'last_error',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'embed_json' => 'array',
            'should_pin' => 'boolean',
            'unpin_previous' => 'boolean',
            'scheduled_at' => 'datetime',
            'status' => ScheduledMessageStatus::class,
            'sent_at' => 'datetime',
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
     * @return BelongsTo<MessageTemplate, $this>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(MessageTemplate::class, 'template_id');
    }

    /**
     * @return HasMany<ScheduledMessageTarget, $this>
     */
    public function targets(): HasMany
    {
        return $this->hasMany(ScheduledMessageTarget::class);
    }

    /**
     * @return BelongsToMany<DiscordChannel, $this>
     */
    public function channels(): BelongsToMany
    {
        return $this->belongsToMany(DiscordChannel::class, 'scheduled_message_targets', 'scheduled_message_id', 'discord_channel_id')
            ->withPivot(['delivery_status', 'discord_message_id', 'error_message', 'delivered_at'])
            ->withTimestamps();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
