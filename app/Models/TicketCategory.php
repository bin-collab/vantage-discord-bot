<?php

namespace App\Models;

use App\Enums\TicketPriority;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TicketCategory extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'code',
        'description',
        'default_priority',
        'is_compliance_only',
        'sla_first_response_minutes',
        'default_channel_id',
        'default_assignee_id',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'default_priority' => TicketPriority::class,
            'is_compliance_only' => 'boolean',
            'sla_first_response_minutes' => 'integer',
            'default_channel_id' => 'string',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<DiscordChannel, $this>
     */
    public function defaultChannel(): BelongsTo
    {
        return $this->belongsTo(DiscordChannel::class, 'default_channel_id', 'channel_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function defaultAssignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'default_assignee_id');
    }

    /**
     * @return HasMany<Ticket, $this>
     */
    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'category_id');
    }
}
