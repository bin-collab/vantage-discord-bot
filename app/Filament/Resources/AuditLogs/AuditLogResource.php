<?php

namespace App\Filament\Resources\AuditLogs;

use App\Enums\AdminNavigationGroup;
use App\Enums\StaffRole;
use App\Filament\Resources\AuditLogs\Pages\ListAuditLogs;
use App\Filament\Resources\AuditLogs\Pages\ViewAuditLog;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class AuditLogResource extends Resource
{
    protected static ?string $model = AuditLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::System;

    protected static ?int $navigationSort = 3;

    public static function getNavigationLabel(): string
    {
        return __('system.audit.nav_label');
    }

    public static function getModelLabel(): string
    {
        return __('system.audit.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('system.audit.plural_label');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $currentUser = auth()->user();

        if (! ($currentUser instanceof User && $currentUser->isOwner())) {
            $ownerUserIds = User::query()
                ->whereHas('roles', fn (Builder $q): Builder => $q->where('slug', StaffRole::Owner->value))
                ->pluck('id')
                ->map(fn ($id): string => (string) $id)
                ->all();

            $ownerRoleId = Role::query()
                ->where('slug', StaffRole::Owner->value)
                ->value('id');

            if ($ownerUserIds !== []) {
                $query->where(function (Builder $q) use ($ownerUserIds): void {
                    $q->where('actor_type', '!=', 'user')
                        ->orWhereNull('actor_id')
                        ->orWhereNotIn('actor_id', $ownerUserIds);
                });

                $query->where(function (Builder $q) use ($ownerUserIds): void {
                    $q->where('resource_type', '!=', User::class)
                        ->orWhereNull('resource_id')
                        ->orWhereNotIn('resource_id', $ownerUserIds);
                });
            }

            if ($ownerRoleId !== null) {
                $ownerRoleIdStr = (string) $ownerRoleId;
                $query->where(function (Builder $q) use ($ownerRoleIdStr): void {
                    $q->where('resource_type', '!=', Role::class)
                        ->orWhereNull('resource_id')
                        ->orWhere('resource_id', '!=', $ownerRoleIdStr);
                });
            }
        }

        return $query;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('system.audit.sections.summary'))
                    ->columns(3)
                    ->schema([
                        TextEntry::make('created_at')
                            ->label(__('system.audit.fields.created_at'))
                            ->dateTime('Y-m-d H:i:s'),
                        TextEntry::make('actor_type')
                            ->label(__('system.audit.fields.actor_type'))
                            ->badge(),
                        TextEntry::make('actor_name')
                            ->label(__('system.audit.fields.actor_name')),
                        TextEntry::make('action')
                            ->label(__('system.audit.fields.action'))
                            ->badge(),
                        TextEntry::make('result')
                            ->label(__('system.audit.fields.result'))
                            ->badge()
                            ->color(fn (string $state): string => $state === 'success' ? 'success' : 'danger'),
                        TextEntry::make('ip_address')
                            ->label(__('system.audit.fields.ip_address')),
                        TextEntry::make('resource_type')
                            ->label(__('system.audit.fields.resource_type')),
                        TextEntry::make('resource_id')
                            ->label(__('system.audit.fields.resource_id')),
                        TextEntry::make('user_agent')
                            ->label(__('system.audit.fields.user_agent'))
                            ->columnSpanFull(),
                    ]),
                Section::make(__('system.audit.sections.snapshot'))
                    ->columns(2)
                    ->schema([
                        TextEntry::make('before_json')
                            ->label(__('system.audit.fields.before_json'))
                            ->formatStateUsing(fn (mixed $state): string => $state ? json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) : '-')
                            ->prose(),
                        TextEntry::make('after_json')
                            ->label(__('system.audit.fields.after_json'))
                            ->formatStateUsing(fn (mixed $state): string => $state ? json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) : '-')
                            ->prose(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')
                    ->label(__('system.audit.fields.created_at'))
                    ->dateTime('Y-m-d H:i:s')
                    ->sortable(),
                TextColumn::make('actor_type')
                    ->label(__('system.audit.fields.type_short'))
                    ->badge(),
                TextColumn::make('actor_name')
                    ->label(__('system.audit.fields.actor_name'))
                    ->searchable(),
                TextColumn::make('action')
                    ->label(__('system.audit.fields.action'))
                    ->badge()
                    ->searchable(),
                TextColumn::make('resource_type')
                    ->label(__('system.audit.fields.resource_short'))
                    ->toggleable(),
                TextColumn::make('result')
                    ->label(__('system.audit.fields.result'))
                    ->badge()
                    ->color(fn (string $state): string => $state === 'success' ? 'success' : 'danger'),
                TextColumn::make('ip_address')
                    ->label(__('system.audit.fields.ip_short'))
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('result')
                    ->label(__('system.audit.fields.result'))
                    ->options([
                        'success' => __('system.audit.results.success'),
                        'failure' => __('system.audit.results.failure'),
                    ]),
                SelectFilter::make('actor_type')
                    ->label(__('system.audit.fields.actor_type'))
                    ->options([
                        'user' => __('system.audit.actor_types.user'),
                        'bot' => __('system.audit.actor_types.bot'),
                        'system' => __('system.audit.actor_types.system'),
                    ]),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAuditLogs::route('/'),
            'view' => ViewAuditLog::route('/{record}'),
        ];
    }
}
