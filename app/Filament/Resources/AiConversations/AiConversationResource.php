<?php

namespace App\Filament\Resources\AiConversations;

use App\Enums\AdminNavigationGroup;
use App\Enums\AiDecisionType;
use App\Filament\Resources\AiConversations\Pages\ListAiConversations;
use App\Filament\Resources\AiConversations\Pages\ViewAiConversation;
use App\Models\AiConversation;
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
use UnitEnum;

class AiConversationResource extends Resource
{
    protected static ?string $model = AiConversation::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleBottomCenterText;

    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::AiFaq;

    protected static ?int $navigationSort = 4;

    public static function getNavigationLabel(): string
    {
        return __('ai.conversation.nav_label');
    }

    public static function getModelLabel(): string
    {
        return __('ai.conversation.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('ai.conversation.plural_label');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('ai.conversation.sections.details'))
                    ->columns(3)
                    ->schema([
                        TextEntry::make('created_at')
                            ->label(__('ai.conversation.fields.created_at'))
                            ->dateTime('Y-m-d H:i:s'),
                        TextEntry::make('discord_user_id')
                            ->label(__('ai.conversation.fields.discord_user_id')),
                        TextEntry::make('decision_type')
                            ->label(__('ai.conversation.fields.decision_type'))
                            ->badge()
                            ->formatStateUsing(fn (AiDecisionType $state): string => $state->label())
                            ->color(fn (AiDecisionType $state): string => $state->color()),
                        TextEntry::make('confidence')
                            ->label(__('ai.conversation.fields.confidence'))
                            ->formatStateUsing(fn (?float $state): string => $state !== null ? number_format($state, 2) : '-'),
                        TextEntry::make('model_used')
                            ->label(__('ai.conversation.fields.model_used'))
                            ->placeholder('-'),
                        TextEntry::make('ticket.ticket_number')
                            ->label(__('ai.conversation.fields.ticket_number'))
                            ->placeholder('-'),
                        TextEntry::make('question')
                            ->label(__('ai.conversation.fields.question'))
                            ->columnSpanFull(),
                        TextEntry::make('answer')
                            ->label(__('ai.conversation.fields.answer'))
                            ->columnSpanFull()
                            ->prose(),
                        TextEntry::make('sources_json')
                            ->label(__('ai.conversation.fields.sources'))
                            ->badge()
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')
                    ->label(__('ai.conversation.fields.created_at'))
                    ->dateTime('Y-m-d H:i')
                    ->sortable(),
                TextColumn::make('discord_user_id')
                    ->label(__('ai.conversation.fields.member_id'))
                    ->searchable(),
                TextColumn::make('question')
                    ->label(__('ai.conversation.fields.question_short'))
                    ->limit(45)
                    ->searchable(),
                TextColumn::make('decision_type')
                    ->label(__('ai.conversation.fields.decision_type_short'))
                    ->badge()
                    ->formatStateUsing(fn (AiDecisionType $state): string => $state->label())
                    ->color(fn (AiDecisionType $state): string => $state->color()),
                TextColumn::make('confidence')
                    ->label(__('ai.conversation.fields.confidence_short'))
                    ->formatStateUsing(fn (?float $state): string => $state !== null ? number_format($state, 2) : '-'),
                TextColumn::make('feedback_rating')
                    ->label(__('ai.conversation.fields.feedback'))
                    ->formatStateUsing(fn (?int $state): string => match ($state) {
                        1 => __('ai.conversation.fields.feedback_helpful'),
                        -1 => __('ai.conversation.fields.feedback_unhelpful'),
                        default => '-',
                    }),
            ])
            ->filters([
                SelectFilter::make('decision_type')
                    ->label(__('ai.conversation.fields.decision_type_short'))
                    ->options(collect(AiDecisionType::cases())->mapWithKeys(
                        fn (AiDecisionType $type): array => [$type->value => $type->label()],
                    )),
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
            'index' => ListAiConversations::route('/'),
            'view' => ViewAiConversation::route('/{record}'),
        ];
    }
}
