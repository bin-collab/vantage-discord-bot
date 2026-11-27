<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WebinarAttendance extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'webinar_id',
        'partner_id',
        'discord_user_id',
        'source',
        'attended',
        'duration_minutes',
        'checked_in_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'attended' => 'boolean',
            'duration_minutes' => 'integer',
            'checked_in_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Webinar, $this>
     */
    public function webinar(): BelongsTo
    {
        return $this->belongsTo(Webinar::class);
    }

    /**
     * @return BelongsTo<Partner, $this>
     */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }
}
