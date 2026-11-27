<?php

namespace App\Filament\Resources\Partners;

use App\Enums\MemberStatus;
use App\Enums\VerificationStatus;
use App\Filament\Resources\Partners\Pages\EditPartner;
use App\Filament\Resources\Partners\Pages\ListPartners;
use App\Models\Partner;
use App\Models\PartnerLevel;
use App\Models\PartnerVerification;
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

    protected static string|UnitEnum|null $navigationGroup = '合作伙伴管理';

    protected static ?string $navigationLabel = '伙伴成员';

    protected static ?string $modelLabel = '合作伙伴';

    protected static ?string $pluralModelLabel = '合作伙伴';

    protected static ?int $navigationSort = 1;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Discord 成员档案')
                    ->columns(2)
                    ->schema([
                        TextInput::make('discord_user_id')
                            ->label('Discord 用户 ID')
                            ->disabled(),
                        TextInput::make('username')
                            ->label('用户名')
                            ->disabled(),
                        TextInput::make('global_name')
                            ->label('全局昵称')
                            ->disabled(),
                        TextInput::make('nickname')
                            ->label('服务器昵称')
                            ->disabled(),
                    ]),
                Section::make('等级与状态控制')
                    ->columns(3)
                    ->schema([
                        Select::make('partner_level_id')
                            ->label('合作伙伴等级')
                            ->relationship('partnerLevel', 'name')
                            ->searchable()
                            ->preload()
                            ->nullable(),
                        Select::make('verification_status')
                            ->label('验证状态')
                            ->options(collect(VerificationStatus::cases())->mapWithKeys(
                                fn (VerificationStatus $status): array => [$status->value => $status->label()],
                            ))
                            ->required(),
                        Select::make('member_status')
                            ->label('成员状态')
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
                    ->label('Discord ID')
                    ->copyable()
                    ->searchable(),
                TextColumn::make('username')
                    ->label('用户名')
                    ->description(fn (Partner $record): ?string => $record->nickname ?? $record->global_name)
                    ->searchable(['username', 'nickname', 'global_name'])
                    ->sortable(),
                TextColumn::make('partnerLevel.name')
                    ->label('等级')
                    ->badge()
                    ->placeholder('未分级')
                    ->sortable(),
                TextColumn::make('verification_status')
                    ->label('验证状态')
                    ->badge()
                    ->formatStateUsing(fn (VerificationStatus $state): string => $state->label())
                    ->color(fn (VerificationStatus $state): string => $state->color()),
                TextColumn::make('member_status')
                    ->label('成员状态')
                    ->badge()
                    ->formatStateUsing(fn (MemberStatus $state): string => $state->label())
                    ->color(fn (MemberStatus $state): string => $state->color()),
                TextColumn::make('sync_status')
                    ->label('同步状态')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'synced' => 'success',
                        'drift' => 'warning',
                        'failed' => 'danger',
                        default => 'gray',
                    })
                    ->tooltip(fn (Partner $record): ?string => $record->sync_error),
                TextColumn::make('synced_at')
                    ->label('最后同步')
                    ->dateTime('Y-m-d H:i')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('partner_level_id')
                    ->label('等级')
                    ->relationship('partnerLevel', 'name'),
                SelectFilter::make('verification_status')
                    ->label('验证状态')
                    ->options(collect(VerificationStatus::cases())->mapWithKeys(
                        fn (VerificationStatus $status): array => [$status->value => $status->label()],
                    )),
                SelectFilter::make('sync_status')
                    ->label('同步状态')
                    ->options([
                        'synced' => '已同步',
                        'drift' => '存在差异 (Drift)',
                        'failed' => '同步失败',
                        'pending' => '待同步',
                    ]),
            ])
            ->recordActions([
                Action::make('changeLevel')
                    ->label('调整等级')
                    ->icon(Heroicon::OutlinedArrowUpCircle)
                    ->visible(fn (Partner $record): bool => auth()->user()?->can('update', $record) ?? false)
                    ->fillForm(fn (Partner $record): array => [
                        'partner_level_id' => $record->partner_level_id,
                    ])
                    ->schema([
                        Select::make('partner_level_id')
                            ->label('目标等级')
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
                            Notification::make()->title('等级已更新并同步至 Discord')->success()->send();
                        } catch (Throwable $exception) {
                            Notification::make()->title('等级已保存，但 Discord 同步失败')->body($exception->getMessage())->warning()->send();
                        }
                    }),
                Action::make('syncRoles')
                    ->label('同步 Role')
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->visible(fn (Partner $record): bool => auth()->user()?->can('update', $record) ?? false)
                    ->action(function (Partner $record): void {
                        /** @var User|null $actor */
                        $actor = auth()->user();
                        try {
                            app(DiscordSyncService::class)->syncPartnerRoles($record, $actor);
                            Notification::make()->title('Discord 身份组同步成功')->success()->send();
                        } catch (Throwable $exception) {
                            Notification::make()->title('同步失败')->body($exception->getMessage())->danger()->send();
                        }
                    }),
                Action::make('approveVerification')
                    ->label('通过验证')
                    ->icon(Heroicon::OutlinedCheckBadge)
                    ->color('success')
                    ->visible(fn (Partner $record): bool => (auth()->user()?->can('update', $record) ?? false) && $record->verification_status !== VerificationStatus::Verified)
                    ->schema([
                        Textarea::make('notes')
                            ->label('审核备注')
                            ->rows(2),
                    ])
                    ->action(function (Partner $record, array $data): void {
                        /** @var User|null $actor */
                        $actor = auth()->user();
                        $before = ['verification_status' => $record->verification_status->value];

                        $record->update(['verification_status' => VerificationStatus::Verified]);
                        PartnerVerification::query()->create([
                            'partner_id' => $record->getKey(),
                            'discord_user_id' => $record->discord_user_id,
                            'verification_type' => 'manual',
                            'status' => 'approved',
                            'notes' => $data['notes'] ?? null,
                            'reviewed_by' => $actor?->getKey(),
                            'reviewed_at' => now()->utc(),
                        ]);

                        app(AuditLogger::class)->record(
                            action: 'partner.verification_approved',
                            resourceType: Partner::class,
                            resourceId: (string) $record->getKey(),
                            before: $before,
                            after: ['verification_status' => VerificationStatus::Verified->value],
                            actor: $actor,
                        );

                        Notification::make()->title('已完成合作伙伴人工验证')->success()->send();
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
