<?php

namespace App\Filament\Resources\Partners;

use App\Enums\AdminNavigationGroup;
use App\Enums\MemberStatus;
use App\Filament\Resources\Partners\Pages\EditPartner;
use App\Filament\Resources\Partners\Pages\ListPartners;
use App\Models\Partner;
use App\Models\PartnerLevel;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Discord\DiscordSyncService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Throwable;
use UnitEnum;

class PartnerResource extends Resource
{
    protected static ?string $model = Partner::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::Members;

    protected static ?int $navigationSort = 1;

    public static function getNavigationLabel(): string
    {
        return __('members.partner.nav_label');
    }

    public static function getModelLabel(): string
    {
        return __('members.partner.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('members.partner.plural_label');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('members.partner.sections.profile'))
                    ->columns(2)
                    ->schema([
                        TextInput::make('discord_user_id')
                            ->label(__('members.partner.fields.discord_user_id'))
                            ->disabled(),
                        TextInput::make('username')
                            ->label(__('members.partner.fields.username'))
                            ->disabled(),
                        TextInput::make('global_name')
                            ->label(__('members.partner.fields.global_name'))
                            ->disabled(),
                        TextInput::make('nickname')
                            ->label(__('members.partner.fields.nickname'))
                            ->disabled(),
                    ]),
                Section::make(__('members.partner.sections.level_status'))
                    ->columns(3)
                    ->schema([
                        Select::make('partner_level_id')
                            ->label(__('members.partner.fields.level'))
                            ->relationship('partnerLevel', 'name')
                            ->searchable()
                            ->preload()
                            ->nullable(),
                        Select::make('member_status')
                            ->label(__('members.partner.fields.member_status'))
                            ->options(collect(MemberStatus::cases())->mapWithKeys(
                                fn (MemberStatus $status): array => [$status->value => $status->label()],
                            ))
                            ->required(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('discord_user_id')
                    ->label(__('members.partner.fields.discord_id'))
                    ->copyable()
                    ->searchable(),
                TextColumn::make('username')
                    ->label(__('members.partner.fields.username'))
                    ->description(fn (Partner $record): ?string => $record->nickname ?? $record->global_name)
                    ->searchable(['username', 'nickname', 'global_name'])
                    ->sortable(),
                TextColumn::make('partnerLevel.name')
                    ->label(__('members.partner.fields.level_short'))
                    ->badge()
                    ->placeholder(__('members.partner.fields.level_placeholder'))
                    ->sortable(),
                TextColumn::make('member_status')
                    ->label(__('members.partner.fields.member_status'))
                    ->badge()
                    ->formatStateUsing(fn (MemberStatus $state): string => $state->label())
                    ->color(fn (MemberStatus $state): string => $state->color()),
                TextColumn::make('sync_status')
                    ->label(__('members.partner.fields.sync_status'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __('members.partner.sync_status_options.'.$state))
                    ->color(fn (string $state): string => match ($state) {
                        'synced' => 'success',
                        'drift' => 'warning',
                        'failed' => 'danger',
                        default => 'gray',
                    })
                    ->tooltip(fn (Partner $record): ?string => $record->sync_error),
                TextColumn::make('synced_at')
                    ->label(__('members.partner.fields.synced_at'))
                    ->dateTime('Y-m-d H:i')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('partner_level_id')
                    ->label(__('members.partner.fields.level_short'))
                    ->relationship('partnerLevel', 'name'),
                SelectFilter::make('sync_status')
                    ->label(__('members.partner.fields.sync_status'))
                    ->options([
                        'synced' => __('members.partner.sync_status_options.synced'),
                        'drift' => __('members.partner.sync_status_options.drift'),
                        'failed' => __('members.partner.sync_status_options.failed'),
                        'pending' => __('members.partner.sync_status_options.pending'),
                    ]),
            ])
            ->recordActions([
                Action::make('changeLevel')
                    ->label(__('members.partner.actions.change_level'))
                    ->icon(Heroicon::OutlinedArrowUpCircle)
                    ->visible(fn (Partner $record): bool => auth()->user()?->can('update', $record) ?? false)
                    ->fillForm(fn (Partner $record): array => [
                        'partner_level_id' => $record->partner_level_id,
                    ])
                    ->schema([
                        Select::make('partner_level_id')
                            ->label(__('members.partner.fields.target_level'))
                            ->options(fn (): array => PartnerLevel::query()->where('is_active', true)->orderBy('sort_order')->pluck('name', 'id')->all())
                            ->nullable()
                            ->searchable(),
                    ])
                    ->action(function (Partner $record, array $data): void {
                        $before = ['partner_level_id' => $record->partner_level_id];
                        $record->update(['partner_level_id' => $data['partner_level_id'] ?? null, 'sync_status' => 'pending']);

                        /** @var User|null $actor */
                        $actor = auth()->user();
                        app(AuditLogger::class)->record(
                            action: 'partner.level_changed',
                            resourceType: Partner::class,
                            resourceId: (string) $record->getKey(),
                            before: $before,
                            after: ['partner_level_id' => $record->partner_level_id],
                            actor: $actor,
                        );

                        try {
                            app(DiscordSyncService::class)->syncPartnerRoles($record, $actor);
                            Notification::make()->title(__('members.partner.notifications.level_updated_synced'))->success()->send();
                        } catch (Throwable $exception) {
                            Notification::make()->title(__('members.partner.notifications.level_saved_sync_failed'))->body($exception->getMessage())->warning()->send();
                        }
                    }),
                Action::make('syncRoles')
                    ->label(__('members.partner.actions.sync_roles'))
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->visible(fn (Partner $record): bool => auth()->user()?->can('update', $record) ?? false)
                    ->action(function (Partner $record): void {
                        /** @var User|null $actor */
                        $actor = auth()->user();
                        try {
                            app(DiscordSyncService::class)->syncPartnerRoles($record, $actor);
                            Notification::make()->title(__('members.partner.notifications.roles_synced'))->success()->send();
                        } catch (Throwable $exception) {
                            Notification::make()->title(__('members.partner.notifications.sync_failed'))->body($exception->getMessage())->danger()->send();
                        }
                    }),
                Action::make('kickPartner')
                    ->label(__('members.partner.actions.kick'))
                    ->icon(Heroicon::OutlinedArrowRightStartOnRectangle)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading(__('members.partner.actions.kick_heading'))
                    ->modalDescription(__('members.partner.actions.kick_description'))
                    ->visible(fn (Partner $record): bool => (auth()->user()?->can('update', $record) ?? false) && $record->member_status !== MemberStatus::Left)
                    ->schema([
                        Textarea::make('reason')
                            ->label(__('members.partner.fields.kick_reason'))
                            ->rows(2),
                    ])
                    ->action(function (Partner $record, array $data): void {
                        /** @var User|null $actor */
                        $actor = auth()->user();

                        try {
                            app(DiscordSyncService::class)->kickPartner($record, $actor, $data['reason'] ?? null);
                            Notification::make()->title(__('members.partner.notifications.kicked', ['username' => $record->username]))->success()->send();
                        } catch (Throwable $exception) {
                            Notification::make()
                                ->title(__('members.partner.notifications.kick_failed'))
                                ->body($exception->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),
                EditAction::make(),
            ]);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPartners::route('/'),
            'edit' => EditPartner::route('/{record}/edit'),
        ];
    }
}
