<?php

namespace App\Filament\Resources\AuditLogs;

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

    protected static string|UnitEnum|null $navigationGroup = '系统设置与安全审计';

    protected static ?string $navigationLabel = '安全审计日志';

    protected static ?string $modelLabel = '审计日志';

    protected static ?string $pluralModelLabel = '安全审计日志';

    protected static ?int $navigationSort = 3;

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
                Section::make('操作摘要')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('created_at')
                            ->label('时间 (UTC)')
                            ->dateTime('Y-m-d H:i:s'),
                        TextEntry::make('actor_type')
                            ->label('操作者类型')
                            ->badge(),
                        TextEntry::make('actor_name')
                            ->label('操作者'),
                        TextEntry::make('action')
                            ->label('动作')
                            ->badge(),
                        TextEntry::make('result')
                            ->label('结果')
                            ->badge()
                            ->color(fn (string $state): string => $state === 'success' ? 'success' : 'danger'),
                        TextEntry::make('ip_address')
                            ->label('IP 地址'),
                        TextEntry::make('resource_type')
                            ->label('目标资源类型'),
                        TextEntry::make('resource_id')
                            ->label('目标资源 ID'),
                        TextEntry::make('user_agent')
                            ->label('User-Agent')
                            ->columnSpanFull(),
                    ]),
                Section::make('变更数据快照')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('before_json')
                            ->label('变更前 (Before)')
                            ->formatStateUsing(fn (mixed $state): string => $state ? json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) : '-')
                            ->prose(),
                        TextEntry::make('after_json')
                            ->label('变更后 (After)')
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
                    ->label('时间 (UTC)')
                    ->dateTime('Y-m-d H:i:s')
                    ->sortable(),
                TextColumn::make('actor_type')
                    ->label('类型')
                    ->badge(),
                TextColumn::make('actor_name')
                    ->label('操作者')
                    ->searchable(),
                TextColumn::make('action')
                    ->label('动作')
                    ->badge()
                    ->searchable(),
                TextColumn::make('resource_type')
                    ->label('资源')
                    ->toggleable(),
                TextColumn::make('result')
                    ->label('结果')
                    ->badge()
                    ->color(fn (string $state): string => $state === 'success' ? 'success' : 'danger'),
                TextColumn::make('ip_address')
                    ->label('IP')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('result')
                    ->label('结果')
                    ->options([
                        'success' => '成功',
                        'failure' => '失败',
                    ]),
                SelectFilter::make('actor_type')
                    ->label('操作者类型')
                    ->options([
                        'user' => '员工',
                        'bot' => 'Discord Bot',
                        'system' => '系统',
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
