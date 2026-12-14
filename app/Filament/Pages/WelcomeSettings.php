<?php

namespace App\Filament\Pages;

use App\Enums\AdminNavigationGroup;
use App\Models\DiscordChannel;
use App\Models\DiscordRole;
use App\Models\DiscordServer;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Discord\DiscordBotClient;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Throwable;
use UnitEnum;

class WelcomeSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::Content;

    protected static ?int $navigationSort = 4;

    protected string $view = 'filament.pages.welcome-settings';

    public static function getNavigationLabel(): string
    {
        return __('content.welcome.nav_label');
    }

    public function getTitle(): string
    {
        return __('content.welcome.title');
    }

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && (
            $user->hasPermission('content.view')
            || $user->hasPermission('content.manage')
            || $user->hasPermission('partners.manage')
        );
    }

    public function canEdit(): bool
    {
        $user = auth()->user();

        return $user instanceof User && (
            $user->hasPermission('content.manage')
            || $user->hasPermission('partners.manage')
        );
    }

    public function mount(): void
    {
        $server = DiscordServer::query()->where('is_active', true)->first();

        $this->form->fill([
            'welcome_enabled' => $server?->welcome_enabled ?? false,
            'welcome_delivery_mode' => $server?->welcome_delivery_mode ?? 'channel',
            'welcome_channel_id' => $server?->welcome_channel_id,
            'default_join_role_id' => $server?->default_join_role_id,
            'welcome_message' => $server?->welcome_message ?? "欢迎 {user} 加入 **{server}** 合作伙伴社群！🎉\n您可以直接使用 `/faq` 向 AI 助理咨询运营规则，或使用 `/ticket` 联系专属支持专员。",
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make(__('content.welcome.sections.auto_welcome'))
                    ->description(__('content.welcome.sections.auto_welcome_desc'))
                    ->schema([
                        Toggle::make('welcome_enabled')
                            ->label(__('content.welcome.fields.welcome_enabled'))
                            ->disabled(fn (): bool => ! $this->canEdit())
                            ->live(),
                        Select::make('welcome_delivery_mode')
                            ->label(__('content.welcome.fields.delivery_mode'))
                            ->options([
                                'channel' => __('content.welcome.delivery_modes.channel'),
                                'dm' => __('content.welcome.delivery_modes.dm'),
                                'dm_or_channel' => __('content.welcome.delivery_modes.dm_or_channel'),
                            ])
                            ->default('channel')
                            ->required()
                            ->disabled(fn (): bool => ! $this->canEdit())
                            ->live(),
                        Select::make('welcome_channel_id')
                            ->label(__('content.welcome.fields.channel_id'))
                            ->options(function (): array {
                                $server = DiscordServer::query()->where('is_active', true)->first();
                                if ($server === null) {
                                    return [];
                                }

                                return DiscordChannel::query()
                                    ->where('server_id', $server->getKey())
                                    ->where('is_active', true)
                                    ->whereIn('channel_type', ['text', 'announcement'])
                                    ->pluck('name', 'channel_id')
                                    ->all();
                            })
                            ->searchable()
                            ->disabled(fn (): bool => ! $this->canEdit())
                            ->visible(fn ($get): bool => ($get('welcome_delivery_mode') ?? 'channel') !== 'dm')
                            ->required(fn ($get): bool => (bool) $get('welcome_enabled') && ($get('welcome_delivery_mode') ?? 'channel') !== 'dm'),
                        Textarea::make('welcome_message')
                            ->label(__('content.welcome.fields.message'))
                            ->rows(5)
                            ->disabled(fn (): bool => ! $this->canEdit())
                            ->helperText(__('content.welcome.fields.message_help')),
                        Select::make('default_join_role_id')
                            ->label(__('content.welcome.fields.default_join_role'))
                            ->helperText(__('content.welcome.fields.default_join_role_help'))
                            ->options(function (): array {
                                $server = DiscordServer::query()->where('is_active', true)->first();
                                if ($server === null) {
                                    return [];
                                }

                                return DiscordRole::query()
                                    ->where('server_id', $server->getKey())
                                    ->where('is_active', true)
                                    ->where('is_managed', false)
                                    ->orderByDesc('position')
                                    ->pluck('name', 'role_id')
                                    ->all();
                            })
                            ->dehydrateStateUsing(fn (mixed $state): ?string => filled($state) ? (string) $state : null)
                            ->searchable()
                            ->nullable()
                            ->disabled(fn (): bool => ! $this->canEdit()),
                    ]),
            ]);
    }

    public function save(): void
    {
        if (! $this->canEdit()) {
            abort(403);
        }

        $data = $this->form->getState();
        $server = DiscordServer::query()->where('is_active', true)->first();

        if ($server === null) {
            Notification::make()->title(__('content.welcome.notifications.no_server'))->warning()->send();

            return;
        }

        $before = [
            'welcome_enabled' => $server->welcome_enabled,
            'welcome_delivery_mode' => $server->welcome_delivery_mode,
            'welcome_channel_id' => $server->welcome_channel_id,
            'default_join_role_id' => $server->default_join_role_id,
        ];

        $deliveryMode = (string) ($data['welcome_delivery_mode'] ?? 'channel');
        $server->update([
            'welcome_enabled' => (bool) ($data['welcome_enabled'] ?? false),
            'welcome_delivery_mode' => $deliveryMode,
            'welcome_channel_id' => $deliveryMode === 'dm' ? null : (filled($data['welcome_channel_id'] ?? null) ? (string) $data['welcome_channel_id'] : null),
            'default_join_role_id' => filled($data['default_join_role_id'] ?? null) ? (string) $data['default_join_role_id'] : null,
            'welcome_message' => $data['welcome_message'] ?? null,
        ]);

        app(AuditLogger::class)->record(
            action: 'discord.welcome_config_updated',
            resourceType: DiscordServer::class,
            resourceId: (string) $server->getKey(),
            before: $before,
            after: [
                'welcome_enabled' => $server->welcome_enabled,
                'welcome_delivery_mode' => $server->welcome_delivery_mode,
                'welcome_channel_id' => $server->welcome_channel_id,
                'default_join_role_id' => $server->default_join_role_id,
            ],
        );

        Notification::make()->title(__('content.welcome.notifications.saved'))->success()->send();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('sendTestWelcome')
                ->label(__('content.welcome.actions.send_test'))
                ->icon(Heroicon::OutlinedPaperAirplane)
                ->color('gray')
                ->visible(function (): bool {
                    if (! $this->canEdit()) {
                        return false;
                    }

                    $server = DiscordServer::query()->where('is_active', true)->first();

                    return $server !== null && $server->welcome_enabled && (
                        filled($server->welcome_channel_id)
                        || filled(auth()->user()?->discord_user_id)
                    );
                })
                ->action(function (): void {
                    $server = DiscordServer::query()->where('is_active', true)->first();
                    if ($server === null) {
                        Notification::make()->title(__('content.welcome.notifications.configure_first'))->warning()->send();

                        return;
                    }

                    /** @var User $actor */
                    $actor = auth()->user();
                    $mentionId = filled($actor->discord_user_id) ? (string) $actor->discord_user_id : '0';
                    $content = $server->renderWelcomeMessage($mentionId, $actor->name);
                    if ($mentionId === '0') {
                        $content = str_replace('<@0>', "**@{$actor->name}**", $content);
                    }

                    $mode = (string) ($server->welcome_delivery_mode ?: 'channel');

                    try {
                        if ($mode !== 'channel' && filled($actor->discord_user_id)) {
                            app(DiscordBotClient::class)->sendDirectMessage(
                                guildId: $server->guild_id,
                                discordUserId: (string) $actor->discord_user_id,
                                content: $content,
                            );
                            Notification::make()->title(__('content.welcome.notifications.test_dm_sent'))->success()->send();

                            return;
                        }

                        if (blank($server->welcome_channel_id)) {
                            Notification::make()->title(__('content.welcome.notifications.bind_or_channel_required'))->warning()->send();

                            return;
                        }

                        app(DiscordBotClient::class)->sendChannelMessage(
                            guildId: $server->guild_id,
                            channelId: (string) $server->welcome_channel_id,
                            content: $content,
                        );
                        Notification::make()->title(__('content.welcome.notifications.test_channel_sent'))->success()->send();
                    } catch (Throwable $exception) {
                        Notification::make()
                            ->title(__('content.welcome.notifications.test_failed'))
                            ->body($exception->getMessage())
                            ->danger()
                            ->send();
                    }
                }),
        ];
    }
}
