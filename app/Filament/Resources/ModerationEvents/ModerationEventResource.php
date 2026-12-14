<?php

namespace App\Filament\Resources\ModerationEvents;

use App\Enums\AdminNavigationGroup;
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

    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::Moderation;

    protected static ?int $navigationSort = 4;

    public static function getNavigationLabel(): string
    {
        return __('moderation.event.nav_label');
    }

    public static function getModelLabel(): string
    {
        return __('moderation.event.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('moderation.event.plural_label');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('moderation.event.sections.details'))
                    ->columns(3)
                    ->schema([
                        TextEntry::make('created_at')
                            ->label(__('moderation.event.fields.triggered_at'))
                            ->dateTime('Y-m-d H:i:s'),
                        TextEntry::make('username')
                            ->label(__('moderation.event.fields.username')),
                        TextEntry::make('discord_user_id')
                            ->label(__('moderation.event.fields.discord_user_id')),
                        TextEntry::make('channel_id')
                            ->label(__('moderation.event.fields.channel_id')),
                        TextEntry::make('rule.name')
                            ->label(__('moderation.event.fields.rule_name')),
                        TextEntry::make('risk_level')
                            ->label(__('moderation.event.fields.risk_level'))
                            ->badge()
                            ->formatStateUsing(fn (ModerationRiskLevel $state): string => $state->label())
                            ->color(fn (ModerationRiskLevel $state): string => $state->color()),
                        TextEntry::make('action_taken')
                            ->label(__('moderation.event.fields.action_taken_auto'))
                            ->badge(),
                        TextEntry::make('review_status')
                            ->label(__('moderation.event.fields.review_status'))
                            ->badge()
                            ->formatStateUsing(fn (ModerationReviewStatus $state): string => $state->label())
                            ->color(fn (ModerationReviewStatus $state): string => $state->color()),
                        TextEntry::make('compliance_notified_at')
                            ->label(__('moderation.event.fields.compliance_notified_at'))
                            ->dateTime('Y-m-d H:i:s')
                            ->placeholder(__('moderation.event.fields.not_escalated')),
                    ]),
                Section::make(__('moderation.event.sections.evidence'))
                    ->schema([
                        TextEntry::make('matched_terms_json')
                            ->label(__('moderation.event.fields.matched_terms'))
                            ->badge(),
                        TextEntry::make('matched_content')
                            ->label(__('moderation.event.fields.matched_content'))
                            ->prose(),
                    ]),
                Section::make(__('moderation.event.sections.review'))
                    ->columns(2)
                    ->schema([
                        TextEntry::make('reviewer.name')
                            ->label(__('moderation.event.fields.reviewer'))
                            ->placeholder(__('moderation.event.fields.pending_review')),
                        TextEntry::make('reviewed_at')
                            ->label(__('moderation.event.fields.reviewed_at'))
                            ->dateTime('Y-m-d H:i:s')
                            ->placeholder('-'),
                        TextEntry::make('review_notes')
                            ->label(__('moderation.event.fields.review_notes'))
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
                    ->label(__('moderation.event.fields.time'))
                    ->dateTime('Y-m-d H:i')
                    ->sortable(),
                TextColumn::make('username')
                    ->label(__('moderation.event.fields.member'))
                    ->description(fn (ModerationEvent $record): string => $record->discord_user_id)
                    ->searchable(['username', 'discord_user_id']),
                TextColumn::make('rule.name')
                    ->label(__('moderation.event.fields.rule_name'))
                    ->searchable(),
                TextColumn::make('risk_level')
                    ->label(__('moderation.event.fields.risk_level'))
                    ->badge()
                    ->formatStateUsing(fn (ModerationRiskLevel $state): string => $state->label())
                    ->color(fn (ModerationRiskLevel $state): string => $state->color()),
                TextColumn::make('action_taken')
                    ->label(__('moderation.event.fields.action_taken'))
                    ->limit(30),
                TextColumn::make('review_status')
                    ->label(__('moderation.event.fields.review_status'))
                    ->badge()
                    ->formatStateUsing(fn (ModerationReviewStatus $state): string => $state->label())
                    ->color(fn (ModerationReviewStatus $state): string => $state->color()),
            ])
            ->filters([
                SelectFilter::make('risk_level')
                    ->label(__('moderation.event.fields.risk_level'))
                    ->options(collect(ModerationRiskLevel::cases())->mapWithKeys(
                        fn (ModerationRiskLevel $level): array => [$level->value => $level->label()],
                    )),
                SelectFilter::make('review_status')
                    ->label(__('moderation.event.fields.review_status'))
                    ->options(collect(ModerationReviewStatus::cases())->mapWithKeys(
                        fn (ModerationReviewStatus $status): array => [$status->value => $status->label()],
                    )),
            ])
            ->recordActions([
                ViewAction::make(),
                Action::make('confirmViolation')
                    ->label(__('moderation.event.actions.confirm_violation'))
                    ->icon(Heroicon::OutlinedCheck)
                    ->color('danger')
                    ->visible(fn (ModerationEvent $record): bool => (auth()->user()?->can('update', $record) ?? false) && $record->review_status !== ModerationReviewStatus::Confirmed)
                    ->schema([
                        Textarea::make('notes')
                            ->label(__('moderation.event.fields.review_notes'))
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
                        Notification::make()->title(__('moderation.event.notifications.confirmed'))->success()->send();
                    }),
                Action::make('markFalsePositive')
                    ->label(__('moderation.event.actions.mark_false_positive'))
                    ->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->color('success')
                    ->visible(fn (ModerationEvent $record): bool => (auth()->user()?->can('update', $record) ?? false) && $record->review_status !== ModerationReviewStatus::FalsePositive)
                    ->schema([
                        Toggle::make('lift_timeout')
                            ->label(__('moderation.event.fields.lift_timeout'))
                            ->default(true),
                        Textarea::make('notes')
                            ->label(__('moderation.event.fields.revoke_reason'))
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
                            Notification::make()->title(__('moderation.event.notifications.marked_false_positive'))->success()->send();
                        } catch (Throwable $exception) {
                            Notification::make()->title(__('moderation.event.notifications.lift_timeout_failed'))->body($exception->getMessage())->warning()->send();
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
