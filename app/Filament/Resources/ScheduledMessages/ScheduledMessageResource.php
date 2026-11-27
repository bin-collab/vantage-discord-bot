<?php

namespace App\Filament\Resources\ScheduledMessages;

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

    protected static string|UnitEnum|null $navigationGroup = '内容与活动运营';

    protected static ?string $navigationLabel = '排程消息与置顶公告';

    protected static ?string $modelLabel = '排程消息';

    protected static ?string $pluralModelLabel = '排程消息与置顶公告';

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('公告与排程设置')
                    ->columns(2)
                    ->schema([
                        TextInput::make('title')
                            ->label('公告标题')
                            ->required()
                            ->maxLength(255),
                        Select::make('status')
                            ->label('状态')
                            ->options([
                                ScheduledMessageStatus::Draft->value => ScheduledMessageStatus::Draft->label(),
                                ScheduledMessageStatus::Scheduled->value => ScheduledMessageStatus::Scheduled->label(),
                                ScheduledMessageStatus::Cancelled->value => ScheduledMessageStatus::Cancelled->label(),
                            ])
                            ->default(ScheduledMessageStatus::Scheduled->value)
                            ->required(),
                        Select::make('channels')
                            ->label('目标发布频道')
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
                            ->label('定时发布时间 (UTC)')
                            ->seconds(false)
                            ->default(now()->utc()->addMinutes(5)),
                        Toggle::make('should_pin')
                            ->label('发布后自动置顶 (Pin)')
                            ->default(false),
                        Toggle::make('unpin_previous')
                            ->label('自动取消该频道旧 Bot 置顶')
                            ->default(false),
                        Textarea::make('content')
                            ->label('消息正文 (支持 Discord Markdown)')
                            ->required()
                            ->columnSpanFull()
                            ->rows(5),
                    ]),
                Section::make('可选 Discord Embed 卡片')
                    ->columns(2)
                    ->schema([
                        TextInput::make('embed_json.title')
                            ->label('Embed 标题'),
                        TextInput::make('embed_json.url')
                            ->label('Embed 链接 (URL)')
                            ->url(),
                        Textarea::make('embed_json.description')
                            ->label('Embed 描述')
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
                    ->label('标题')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('channels.name')
                    ->label('目标频道')
                    ->badge(),
                TextColumn::make('scheduled_at')
                    ->label('排程时间 (UTC)')
                    ->dateTime('Y-m-d H:i')
                    ->sortable(),
                IconColumn::make('should_pin')
                    ->label('置顶')
                    ->boolean(),
                TextColumn::make('status')
                    ->label('状态')
                    ->badge()
                    ->formatStateUsing(fn (ScheduledMessageStatus $state): string => $state->label())
                    ->color(fn (ScheduledMessageStatus $state): string => $state->color()),
                TextColumn::make('sent_at')
                    ->label('发送时间')
                    ->dateTime('Y-m-d H:i')
                    ->placeholder('-'),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('状态')
                    ->options(collect(ScheduledMessageStatus::cases())->mapWithKeys(
                        fn (ScheduledMessageStatus $status): array => [$status->value => $status->label()],
                    )),
            ])
            ->recordActions([
                Action::make('sendNow')
                    ->label('立即发送 / 重试')
                    ->icon(Heroicon::OutlinedPaperAirplane)
                    ->color('primary')
                    ->visible(fn (ScheduledMessage $record): bool => (auth()->user()?->can('update', $record) ?? false) && $record->status !== ScheduledMessageStatus::Sent)
                    ->action(function (ScheduledMessage $record): void {
                        /** @var User|null $actor */
                        $actor = auth()->user();
                        app(ContentDispatchService::class)->dispatchMessage($record, $actor);

                        if ($record->fresh()->status === ScheduledMessageStatus::Sent) {
                            Notification::make()->title('消息已发送至目标 Discord 频道')->success()->send();
                        } else {
                            Notification::make()->title('部分或全部频道发送失败')->body($record->fresh()->last_error)->danger()->send();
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
