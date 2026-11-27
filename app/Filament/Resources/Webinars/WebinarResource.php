<?php

namespace App\Filament\Resources\Webinars;

use App\Enums\WebinarStatus;
use App\Filament\Resources\Webinars\Pages\CreateWebinar;
use App\Filament\Resources\Webinars\Pages\EditWebinar;
use App\Filament\Resources\Webinars\Pages\ListWebinars;
use App\Filament\Resources\Webinars\Pages\ViewWebinar;
use App\Models\Webinar;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class WebinarResource extends Resource
{
    protected static ?string $model = Webinar::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedVideoCamera;

    protected static string|UnitEnum|null $navigationGroup = '内容与活动运营';

    protected static ?string $navigationLabel = '每月网络研讨会 (Webinar)';

    protected static ?string $modelLabel = '网络研讨会';

    protected static ?string $pluralModelLabel = '网络研讨会';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('研讨会信息')
                    ->columns(2)
                    ->schema([
                        TextInput::make('title')
                            ->label('研讨会主题')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('speaker')
                            ->label('主讲人')
                            ->maxLength(255),
                        Select::make('announce_channel_id')
                            ->label('通知与回顾发布频道')
                            ->relationship(
                                name: 'announceChannel',
                                titleAttribute: 'name',
                                modifyQueryUsing: fn (Builder $query): Builder => $query
                                    ->where('is_active', true)
                                    ->whereIn('channel_type', ['text', 'announcement']),
                            )
                            ->searchable()
                            ->preload()
                            ->required(),
                        Select::make('status')
                            ->label('状态')
                            ->options(collect(WebinarStatus::cases())->mapWithKeys(
                                fn (WebinarStatus $status): array => [$status->value => $status->label()],
                            ))
                            ->default(WebinarStatus::Scheduled->value)
                            ->required(),
                        DateTimePicker::make('start_at')
                            ->label('开始时间 (UTC)')
                            ->seconds(false)
                            ->required(),
                        DateTimePicker::make('end_at')
                            ->label('结束时间 (UTC)')
                            ->seconds(false),
                        TextInput::make('timezone')
                            ->label('展示时区')
                            ->default('Asia/Shanghai')
                            ->required(),
                        TextInput::make('meeting_url')
                            ->label('参会链接')
                            ->url(),
                        Textarea::make('description')
                            ->label('议程介绍')
                            ->columnSpanFull()
                            ->rows(3),
                    ]),
                Section::make('会后录影与重点回顾')
                    ->schema([
                        TextInput::make('recording_url')
                            ->label('录影回放链接')
                            ->url(),
                        Textarea::make('summary')
                            ->label('重点回顾摘要')
                            ->rows(5),
                    ]),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('研讨会概览')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('title')
                            ->label('主题'),
                        TextEntry::make('speaker')
                            ->label('主讲人')
                            ->placeholder('-'),
                        TextEntry::make('status')
                            ->label('状态')
                            ->badge()
                            ->formatStateUsing(fn (WebinarStatus $state): string => $state->label())
                            ->color(fn (WebinarStatus $state): string => $state->color()),
                        TextEntry::make('start_at')
                            ->label('开始时间 (UTC)')
                            ->dateTime('Y-m-d H:i'),
                        TextEntry::make('announceChannel.name')
                            ->label('发布频道')
                            ->badge(),
                        TextEntry::make('meeting_url')
                            ->label('参会链接')
                            ->placeholder('-'),
                        TextEntry::make('registrations_count')
                            ->label('报名人数')
                            ->state(fn (Webinar $record): int => $record->registrations()->count()),
                        TextEntry::make('attendances_count')
                            ->label('实际出席人数')
                            ->state(fn (Webinar $record): int => $record->attendances()->where('attended', true)->count()),
                        TextEntry::make('attendance_rate')
                            ->label('出席率')
                            ->state(function (Webinar $record): string {
                                $reg = $record->registrations()->count();
                                $att = $record->attendances()->where('attended', true)->count();

                                return $reg > 0 ? round(($att / $reg) * 100, 1).'%' : '-';
                            }),
                        TextEntry::make('recording_url')
                            ->label('回放录影')
                            ->columnSpanFull()
                            ->placeholder('尚未录入'),
                        TextEntry::make('summary')
                            ->label('重点回顾')
                            ->columnSpanFull()
                            ->prose()
                            ->placeholder('尚未录入'),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('start_at', 'desc')
            ->columns([
                TextColumn::make('title')
                    ->label('主题')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('speaker')
                    ->label('主讲人')
                    ->placeholder('-'),
                TextColumn::make('start_at')
                    ->label('开始时间 (UTC)')
                    ->dateTime('Y-m-d H:i')
                    ->sortable(),
                TextColumn::make('registrations_count')
                    ->label('报名')
                    ->counts('registrations'),
                TextColumn::make('attendances_count')
                    ->label('出席')
                    ->counts('attendances'),
                TextColumn::make('status')
                    ->label('状态')
                    ->badge()
                    ->formatStateUsing(fn (WebinarStatus $state): string => $state->label())
                    ->color(fn (WebinarStatus $state): string => $state->color()),
            ])
            ->recordActions([
                ViewAction::make(),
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
            'index' => ListWebinars::route('/'),
            'create' => CreateWebinar::route('/create'),
            'view' => ViewWebinar::route('/{record}'),
            'edit' => EditWebinar::route('/{record}/edit'),
        ];
    }
}
