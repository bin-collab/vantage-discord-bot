<?php

namespace App\Filament\Resources\Webinars;

use App\Enums\AdminNavigationGroup;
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

    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::Content;

    protected static ?int $navigationSort = 3;

    public static function getNavigationLabel(): string
    {
        return __('content.webinar.nav_label');
    }

    public static function getModelLabel(): string
    {
        return __('content.webinar.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('content.webinar.plural_label');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('content.webinar.sections.info'))
                    ->columns(2)
                    ->schema([
                        TextInput::make('title')
                            ->label(__('content.webinar.fields.title'))
                            ->required()
                            ->maxLength(255),
                        TextInput::make('speaker')
                            ->label(__('content.webinar.fields.speaker'))
                            ->maxLength(255),
                        Select::make('announce_channel_id')
                            ->label(__('content.webinar.fields.announce_channel'))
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
                            ->label(__('content.webinar.fields.status'))
                            ->options(collect(WebinarStatus::cases())->mapWithKeys(
                                fn (WebinarStatus $status): array => [$status->value => $status->label()],
                            ))
                            ->default(WebinarStatus::Scheduled->value)
                            ->required(),
                        DateTimePicker::make('start_at')
                            ->label(__('content.webinar.fields.start_at'))
                            ->seconds(false)
                            ->required(),
                        DateTimePicker::make('end_at')
                            ->label(__('content.webinar.fields.end_at'))
                            ->seconds(false),
                        TextInput::make('timezone')
                            ->label(__('content.webinar.fields.timezone'))
                            ->default('Asia/Shanghai')
                            ->required(),
                        TextInput::make('meeting_url')
                            ->label(__('content.webinar.fields.meeting_url'))
                            ->url(),
                        Textarea::make('description')
                            ->label(__('content.webinar.fields.description'))
                            ->columnSpanFull()
                            ->rows(3),
                    ]),
                Section::make(__('content.webinar.sections.recap'))
                    ->schema([
                        TextInput::make('recording_url')
                            ->label(__('content.webinar.fields.recording_url'))
                            ->url(),
                        Textarea::make('summary')
                            ->label(__('content.webinar.fields.summary'))
                            ->rows(5),
                    ]),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('content.webinar.sections.overview'))
                    ->columns(3)
                    ->schema([
                        TextEntry::make('title')
                            ->label(__('content.webinar.fields.title_short')),
                        TextEntry::make('speaker')
                            ->label(__('content.webinar.fields.speaker'))
                            ->placeholder('-'),
                        TextEntry::make('status')
                            ->label(__('content.webinar.fields.status'))
                            ->badge()
                            ->formatStateUsing(fn (WebinarStatus $state): string => $state->label())
                            ->color(fn (WebinarStatus $state): string => $state->color()),
                        TextEntry::make('start_at')
                            ->label(__('content.webinar.fields.start_at'))
                            ->dateTime('Y-m-d H:i'),
                        TextEntry::make('announceChannel.name')
                            ->label(__('content.webinar.fields.channel_short'))
                            ->badge(),
                        TextEntry::make('meeting_url')
                            ->label(__('content.webinar.fields.meeting_url'))
                            ->placeholder('-'),
                        TextEntry::make('registrations_count')
                            ->label(__('content.webinar.fields.registrations_count'))
                            ->state(fn (Webinar $record): int => $record->registrations()->count()),
                        TextEntry::make('attendances_count')
                            ->label(__('content.webinar.fields.attendances_count'))
                            ->state(fn (Webinar $record): int => $record->attendances()->where('attended', true)->count()),
                        TextEntry::make('attendance_rate')
                            ->label(__('content.webinar.fields.attendance_rate'))
                            ->state(function (Webinar $record): string {
                                $reg = $record->registrations()->count();
                                $att = $record->attendances()->where('attended', true)->count();

                                return $reg > 0 ? round(($att / $reg) * 100, 1).'%' : '-';
                            }),
                        TextEntry::make('recording_url')
                            ->label(__('content.webinar.fields.recording_short'))
                            ->columnSpanFull()
                            ->placeholder(__('content.webinar.fields.not_entered')),
                        TextEntry::make('summary')
                            ->label(__('content.webinar.fields.summary_short'))
                            ->columnSpanFull()
                            ->prose()
                            ->placeholder(__('content.webinar.fields.not_entered')),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('start_at', 'desc')
            ->columns([
                TextColumn::make('title')
                    ->label(__('content.webinar.fields.title_short'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('speaker')
                    ->label(__('content.webinar.fields.speaker'))
                    ->placeholder('-'),
                TextColumn::make('start_at')
                    ->label(__('content.webinar.fields.start_at'))
                    ->dateTime('Y-m-d H:i')
                    ->sortable(),
                TextColumn::make('registrations_count')
                    ->label(__('content.webinar.fields.registrations_short'))
                    ->counts('registrations'),
                TextColumn::make('attendances_count')
                    ->label(__('content.webinar.fields.attendances_short'))
                    ->counts('attendances'),
                TextColumn::make('status')
                    ->label(__('content.webinar.fields.status'))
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
