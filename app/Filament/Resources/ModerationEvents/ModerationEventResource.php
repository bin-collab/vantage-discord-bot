<?php

namespace App\Filament\Resources\ModerationEvents;

use App\Enums\ModerationReviewStatus;
use App\Enums\ModerationRiskLevel;
use App\Filament\Resources\ModerationEvents\Pages\ListModerationEvents;
use App\Filament\Resources\ModerationEvents\Pages\ViewModerationEvent;
use App\Models\ModerationEvent;
use App\Models\User;
use App\Services\Moderation\ModerationService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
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

class ModerationEventResource extends Resource
{
    protected static ?string $model = ModerationEvent::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedExclamationTriangle;

    protected static string|UnitEnum|null $navigationGroup = '风控与审核管理';

    protected static ?string $navigationLabel = '违规事件与人工复核';

    protected static ?string $modelLabel = '违规事件';

    protected static ?string $pluralModelLabel = '违规事件';

    protected static ?int $navigationSort = 4;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('事件详情')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('created_at')
                            ->label('触发时间 (UTC)')
                            ->dateTime('Y-m-d H:i:s'),
                        TextEntry::make('username')
                            ->label('触发成员'),
                        TextEntry::make('discord_user_id')
                            ->label('Discord User ID'),
                        TextEntry::make('channel_id')
                            ->label('频道 ID'),
                        TextEntry::make('rule.name')
                            ->label('命中规则'),
                        TextEntry::make('risk_level')
                            ->label('风险等级')
                            ->badge()
                            ->formatStateUsing(fn (ModerationRiskLevel $state): string => $state->label())
                            ->color(fn (ModerationRiskLevel $state): string => $state->color()),
                        TextEntry::make('action_taken')
                            ->label('自动执行动作')
                            ->badge(),
                        TextEntry::make('review_status')
                            ->label('复核状态')
                            ->badge()
                            ->formatStateUsing(fn (ModerationReviewStatus $state): string => $state->label())
                            ->color(fn (ModerationReviewStatus $state): string => $state->color()),
                        TextEntry::make('compliance_notified_at')
                            ->label('合规升级时间')
                            ->dateTime('Y-m-d H:i:s')
                            ->placeholder('未触发升级'),
                    ]),
                Section::make('消息证据快照')
                    ->schema([
                        TextEntry::make('matched_terms_json')
                            ->label('命中词条 / 特征')
                            ->badge(),
                        TextEntry::make('matched_content')
                            ->label('原始消息内容')
                            ->prose(),
                    ]),
                Section::make('人工复核记录')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('reviewer.name')
                            ->label('复核人员')
                            ->placeholder('待处理'),
                        TextEntry::make('reviewed_at')
                            ->label('复核时间')
                            ->dateTime('Y-m-d H:i:s')
                            ->placeholder('-'),
                        TextEntry::make('review_notes')
                            ->label('复核备注')
                            ->columnSpanFull()
                            ->placeholder('-'),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')
                    ->label('时间')
                    ->dateTime('Y-m-d H:i')
                    ->sortable(),
                TextColumn::make('username')
                    ->label('成员')
                    ->description(fn (ModerationEvent $record): string => $record->discord_user_id)
                    ->searchable(['username', 'discord_user_id']),
                TextColumn::make('rule.name')
                    ->label('命中规则')
                    ->searchable(),
                TextColumn::make('risk_level')
                    ->label('风险等级')
                    ->badge()
                    ->formatStateUsing(fn (ModerationRiskLevel $state): string => $state->label())
                    ->color(fn (ModerationRiskLevel $state): string => $state->color()),
                TextColumn::make('action_taken')
                    ->label('已执行动作')
                    ->limit(30),
                TextColumn::make('review_status')
                    ->label('复核状态')
                    ->badge()
                    ->formatStateUsing(fn (ModerationReviewStatus $state): string => $state->label())
                    ->color(fn (ModerationReviewStatus $state): string => $state->color()),
            ])
            ->filters([
                SelectFilter::make('risk_level')
                    ->label('风险等级')
                    ->options(collect(ModerationRiskLevel::cases())->mapWithKeys(
                        fn (ModerationRiskLevel $level): array => [$level->value => $level->label()],
                    )),
                SelectFilter::make('review_status')
                    ->label('复核状态')
                    ->options(collect(ModerationReviewStatus::cases())->mapWithKeys(
                        fn (ModerationReviewStatus $status): array => [$status->value => $status->label()],
                    )),
            ])
            ->recordActions([
                ViewAction::make(),
                Action::make('confirmViolation')
                    ->label('确认违规')
                    ->icon(Heroicon::OutlinedCheck)
                    ->color('danger')
                    ->visible(fn (ModerationEvent $record): bool => (auth()->user()?->can('update', $record) ?? false) && $record->review_status !== ModerationReviewStatus::Confirmed)
                    ->schema([
                        Textarea::make('notes')
                            ->label('复核备注')
                            ->rows(2),
                    ])
                    ->action(function (ModerationEvent $record, array $data): void {
                        /** @var User $reviewer */
                        $reviewer = auth()->user();
                        app(ModerationService::class)->reviewEvent(
                            event: $record,
                            status: ModerationReviewStatus::Confirmed,
                            notes: $data['notes'] ?? null,
                            reviewer: $reviewer,
                        );
                        Notification::make()->title('已确认为违规事件')->success()->send();
                    }),
                Action::make('markFalsePositive')
                    ->label('误报撤销')
                    ->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->color('success')
                    ->visible(fn (ModerationEvent $record): bool => (auth()->user()?->can('update', $record) ?? false) && $record->review_status !== ModerationReviewStatus::FalsePositive)
                    ->schema([
                        Toggle::make('lift_timeout')
                            ->label('同时解除 Discord 禁言 (Timeout)')
                            ->default(true),
                        Textarea::make('notes')
                            ->label('撤销原因')
                            ->required()
                            ->rows(2),
                    ])
                    ->action(function (ModerationEvent $record, array $data): void {
                        /** @var User $reviewer */
                        $reviewer = auth()->user();
                        try {
                            app(ModerationService::class)->reviewEvent(
                                event: $record,
                                status: ModerationReviewStatus::FalsePositive,
                                notes: $data['notes'] ?? null,
                                reviewer: $reviewer,
                                liftTimeout: (bool) ($data['lift_timeout'] ?? false),
                            );
                            Notification::make()->title('已标记为误报并记录审计')->success()->send();
                        } catch (Throwable $exception) {
                            Notification::make()->title('解除禁言失败')->body($exception->getMessage())->warning()->send();
                        }
                    }),
            ]);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListModerationEvents::route('/'),
            'view' => ViewModerationEvent::route('/{record}'),
        ];
    }
}
