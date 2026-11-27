<?php

namespace App\Models;

use App\Enums\WebinarStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Webinar extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'server_id',
        'announce_channel_id',
        'title',
        'speaker',
        'description',
        'meeting_url',
        'recording_url',
        'summary',
        'start_at',
        'end_at',
        'timezone',
        'status',
        'reminded_24h_at',
        'reminded_1h_at',
        'started_notified_at',
        'recap_published_at',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'start_at' => 'datetime',
            'end_at' => 'datetime',
            'status' => WebinarStatus::class,
            'reminded_24h_at' => 'datetime',
            'reminded_1h_at' => 'datetime',
            'started_notified_at' => 'datetime',
            'recap_published_at' => 'datetime',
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
    public function announceChannel(): BelongsTo
    {
        return $this->belongsTo(DiscordChannel::class, 'announce_channel_id');
    }

    /**
     * @return HasMany<WebinarRegistration, $this>
     */
    public function registrations(): HasMany
    {
        return $this->hasMany(WebinarRegistration::class);
    }

    /**
     * @return HasMany<WebinarAttendance, $this>
     */
    public function attendances(): HasMany
    {
        return $this->hasMany(WebinarAttendance::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
