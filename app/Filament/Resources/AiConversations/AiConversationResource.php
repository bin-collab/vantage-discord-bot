<?php

namespace App\Filament\Resources\AiConversations;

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

    protected static string|UnitEnum|null $navigationGroup = 'AI 助理与 FAQ';

    protected static ?string $navigationLabel = 'AI 问答记录';

    protected static ?string $modelLabel = 'AI 问答记录';

    protected static ?string $pluralModelLabel = 'AI 问答记录';

    protected static ?int $navigationSort = 4;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('问答详情')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('created_at')
                            ->label('时间 (UTC)')
                            ->dateTime('Y-m-d H:i:s'),
                        TextEntry::make('discord_user_id')
                            ->label('Discord User ID'),
                        TextEntry::make('decision_type')
                            ->label('决策结果')
                            ->badge()
                            ->formatStateUsing(fn (AiDecisionType $state): string => $state->label())
                            ->color(fn (AiDecisionType $state): string => $state->color()),
                        TextEntry::make('confidence')
                            ->label('检索置信度')
                            ->formatStateUsing(fn (?float $state): string => $state !== null ? number_format($state, 2) : '-'),
                        TextEntry::make('model_used')
                            ->label('模型')
                            ->placeholder('-'),
                        TextEntry::make('ticket.ticket_number')
                            ->label('转接工单号')
                            ->placeholder('-'),
                        TextEntry::make('question')
                            ->label('提问内容')
                            ->columnSpanFull(),
                        TextEntry::make('answer')
                            ->label('助理答复')
                            ->columnSpanFull()
                            ->prose(),
                        TextEntry::make('sources_json')
                            ->label('引用知识来源')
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
                    ->label('时间')
                    ->dateTime('Y-m-d H:i')
                    ->sortable(),
                TextColumn::make('discord_user_id')
                    ->label('成员 ID')
                    ->searchable(),
                TextColumn::make('question')
                    ->label('问题')
                    ->limit(45)
                    ->searchable(),
                TextColumn::make('decision_type')
                    ->label('决策类型')
                    ->badge()
                    ->formatStateUsing(fn (AiDecisionType $state): string => $state->label())
                    ->color(fn (AiDecisionType $state): string => $state->color()),
                TextColumn::make('confidence')
                    ->label('置信度')
                    ->formatStateUsing(fn (?float $state): string => $state !== null ? number_format($state, 2) : '-'),
                TextColumn::make('feedback_rating')
                    ->label('反馈')
                    ->formatStateUsing(fn (?int $state): string => match ($state) {
                        1 => '有帮助',
                        -1 => '待改进',
                        default => '-',
                    }),
            ])
            ->filters([
                SelectFilter::make('decision_type')
                    ->label('决策类型')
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
