<?php

namespace App\Models;

use App\Enums\MemberStatus;
use App\Enums\VerificationStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Partner extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'server_id',
        'discord_user_id',
        'username',
        'global_name',
        'nickname',
        'avatar_hash',
        'partner_level_id',
        'verification_status',
        'member_status',
        'discord_role_ids',
        'sync_status',
        'sync_error',
        'joined_at',
        'last_active_at',
        'synced_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'verification_status' => VerificationStatus::class,
            'member_status' => MemberStatus::class,
            'discord_role_ids' => 'array',
            'joined_at' => 'datetime',
            'last_active_at' => 'datetime',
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
     * @return BelongsTo<PartnerLevel, $this>
     */
    public function partnerLevel(): BelongsTo
    {
        return $this->belongsTo(PartnerLevel::class);
    }

    /**
     * @return HasMany<PartnerVerification, $this>
     */
    public function verifications(): HasMany
    {
        return $this->hasMany(PartnerVerification::class);
    }

    public function displayName(): string
    {
        return $this->nickname ?? $this->global_name ?? $this->username;
    }
}
