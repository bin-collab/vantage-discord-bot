<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DiscordServer extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'guild_id',
        'name',
        'icon_hash',
        'member_count',
        'compliance_channel_id',
        'welcome_enabled',
        'welcome_delivery_mode',
        'welcome_channel_id',
        'default_join_role_id',
        'welcome_message',
        'is_active',
        'last_synced_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'member_count' => 'integer',
            'welcome_enabled' => 'boolean',
            'default_join_role_id' => 'string',
            'is_active' => 'boolean',
            'last_synced_at' => 'datetime',
        ];
    }

    public function renderWelcomeMessage(string $discordUserId, string $username): string
    {
        $template = filled($this->welcome_message)
            ? (string) $this->welcome_message
            : "欢迎 {user} 加入 **{server}** 合作伙伴社群！🎉\n您可以直接使用 `/faq` 向 AI 助理咨询运营规则，或使用 `/ticket` 联系专属支持专员。";

        return strtr($template, [
            '{user}' => "<@{$discordUserId}>",
            '{username}' => $username,
            '{server}' => $this->name,
        ]);
    }

    /**
     * @return HasMany<DiscordChannel, $this>
     */
    public function channels(): HasMany
    {
        return $this->hasMany(DiscordChannel::class, 'server_id');
    }

    /**
     * @return HasMany<DiscordRole, $this>
     */
    public function roles(): HasMany
    {
        return $this->hasMany(DiscordRole::class, 'server_id');
    }

    /**
     * @return HasMany<Partner, $this>
     */
    public function partners(): HasMany
    {
        return $this->hasMany(Partner::class, 'server_id');
    }
}
