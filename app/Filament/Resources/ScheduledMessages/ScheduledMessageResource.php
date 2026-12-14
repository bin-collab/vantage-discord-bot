<?php

namespace App\Filament\Resources\ScheduledMessages;

use App\Enums\AdminNavigationGroup;
use App\Enums\ScheduledMessageStatus;
use App\Filament\Resources\ScheduledMessages\Pages\CreateScheduledMessage;
use App\Filament\Resources\ScheduledMessages\Pages\EditScheduledMessage;
use App\Filament\Resources\ScheduledMessages\Pages\ListScheduledMessages;
use App\Models\ScheduledMessage;
use App\Models\User;
use App\Services\Content\ContentDispatchService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class ScheduledMessageResource extends Resource
{
    protected static ?string $model = ScheduledMessage::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::Content;

    protected static ?int $navigationSort = 1;

    public static function getNavigationLabel(): string
    {
        return __('content.scheduled.nav_label');
    }

    public static function getModelLabel(): string
    {
        return __('content.scheduled.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('content.scheduled.plural_label');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('content.scheduled.sections.schedule'))
                    ->columns(2)
                    ->schema([
                        TextInput::make('title')
                            ->label(__('content.scheduled.fields.title'))
                            ->required()
                            ->maxLength(255),
                        Select::make('status')
                            ->label(__('content.scheduled.fields.status'))
                            ->options([
                                ScheduledMessageStatus::Draft->value => ScheduledMessageStatus::Draft->label(),
                                ScheduledMessageStatus::Scheduled->value => ScheduledMessageStatus::Scheduled->label(),
                                ScheduledMessageStatus::Cancelled->value => ScheduledMessageStatus::Cancelled->label(),
                            ])
                            ->default(ScheduledMessageStatus::Scheduled->value)
                            ->required(),
                        Select::make('channels')
                            ->label(__('content.scheduled.fields.channels'))
                            ->relationship(
                                name: 'channels',
                                titleAttribute: 'name',
                                modifyQueryUsing: fn (Builder $query): Builder => $query
                                    ->where('is_active', true)
                                    ->whereIn('channel_type', ['text', 'announcement']),
                            )
                            ->multiple()
                            ->preload()
                            ->required(),
                        DateTimePicker::make('scheduled_at')
                            ->label(__('content.scheduled.fields.scheduled_at'))
                            ->seconds(false)
                            ->default(now()->addMinutes(5)),
                        Toggle::make('should_pin')
                            ->label(__('content.scheduled.fields.should_pin'))
                            ->default(false),
                        Toggle::make('unpin_previous')
                            ->label(__('content.scheduled.fields.unpin_previous'))
                            ->default(false),
                        Textarea::make('content')
                            ->label(__('content.scheduled.fields.content'))
                            ->required()
                            ->columnSpanFull()
                            ->rows(5),
                    ]),
                Section::make(__('content.scheduled.sections.embed'))
                    ->columns(2)
                    ->schema([
                        TextInput::make('embed_json.title')
                            ->label(__('content.scheduled.fields.embed_title')),
                        TextInput::make('embed_json.url')
                            ->label(__('content.scheduled.fields.embed_url'))
                            ->url(),
                        Textarea::make('embed_json.description')
                            ->label(__('content.scheduled.fields.embed_description'))
                            ->columnSpanFull()
                            ->rows(3),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('title')
                    ->label(__('content.scheduled.fields.title_short'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('channels.name')
                    ->label(__('content.scheduled.fields.channels_short'))
                    ->badge(),
                TextColumn::make('scheduled_at')
                    ->label(__('content.scheduled.fields.scheduled_short'))
                    ->dateTime('Y-m-d H:i')
                    ->sortable(),
                IconColumn::make('should_pin')
                    ->label(__('content.scheduled.fields.pin_short'))
                    ->boolean(),
                TextColumn::make('status')
                    ->label(__('content.scheduled.fields.status'))
                    ->badge()
                    ->formatStateUsing(fn (ScheduledMessageStatus $state): string => $state->label())
                    ->color(fn (ScheduledMessageStatus $state): string => $state->color()),
                TextColumn::make('sent_at')
                    ->label(__('content.scheduled.fields.sent_at'))
                    ->dateTime('Y-m-d H:i')
                    ->placeholder('-'),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('content.scheduled.fields.status'))
                    ->options(collect(ScheduledMessageStatus::cases())->mapWithKeys(
                        fn (ScheduledMessageStatus $status): array => [$status->value => $status->label()],
                    )),
            ])
            ->recordActions([
                Action::make('sendNow')
                    ->label(__('content.scheduled.actions.send_now'))
                    ->icon(Heroicon::OutlinedPaperAirplane)
                    ->color('primary')
                    ->visible(fn (ScheduledMessage $record): bool => (auth()->user()?->can('update', $record) ?? false) && $record->status !== ScheduledMessageStatus::Sent)
                    ->action(function (ScheduledMessage $record): void {
                        /** @var User|null $actor */
                        $actor = auth()->user();
                        app(ContentDispatchService::class)->dispatchMessage($record, $actor);

                        if ($record->fresh()->status === ScheduledMessageStatus::Sent) {
                            Notification::make()->title(__('content.scheduled.notifications.sent'))->success()->send();
                        } else {
                            Notification::make()->title(__('content.scheduled.notifications.failed'))->body($record->fresh()->last_error)->danger()->send();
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
            'index' => ListScheduledMessages::route('/'),
            'create' => CreateScheduledMessage::route('/create'),
            'edit' => EditScheduledMessage::route('/{record}/edit'),
        ];
    }
}
