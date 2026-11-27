<?php

namespace App\Filament\Resources\ModerationKeywords;

use App\Filament\Resources\ModerationKeywords\Pages\CreateModerationKeyword;
use App\Filament\Resources\ModerationKeywords\Pages\EditModerationKeyword;
use App\Filament\Resources\ModerationKeywords\Pages\ListModerationKeywords;
use App\Models\ModerationKeyword;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class ModerationKeywordResource extends Resource
{
    protected static ?string $model = ModerationKeyword::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFunnel;

    protected static string|UnitEnum|null $navigationGroup = '风控与审核管理';

    protected static ?string $navigationLabel = '敏感词与域名黑名单';

    protected static ?string $modelLabel = '风控词条';

    protected static ?string $pluralModelLabel = '敏感词与域名黑名单';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('词条配置')
                    ->columns(2)
                    ->schema([
                        Select::make('rule_id')
                            ->label('关联风控规则')
                            ->relationship('rule', 'name')
                            ->searchable()
                            ->preload()
                            ->nullable(),
                        Select::make('category')
                            ->label('分类')
                            ->options([
                                'competitor_broker' => '竞争券商推广',
                                'scam_phishing' => '诈骗与钓鱼',
                                'impersonation' => '假冒官方客服',
                                'sensitive_keyword' => '其他敏感词',
                            ])
                            ->required(),
                        TextInput::make('keyword')
                            ->label('关键词 / 域名 / 正则表达式')
                            ->required()
                            ->maxLength(255),
                        Select::make('match_type')
                            ->label('匹配模式')
                            ->options([
                                'contains' => '包含匹配 (Contains)',
                                'domain' => '域名匹配 (Domain)',
                                'exact' => '完全匹配 (Exact)',
                                'regex' => '正则匹配 (Regex)',
                            ])
                            ->default('contains')
                            ->required(),
                        Toggle::make('is_enabled')
                            ->label('启用')
                            ->default(true),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('keyword')
                    ->label('关键词 / 域名')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('category')
                    ->label('分类')
                    ->badge(),
                TextColumn::make('match_type')
                    ->label('匹配模式')
                    ->badge(),
                TextColumn::make('rule.name')
                    ->label('关联规则')
                    ->placeholder('按分类匹配'),
                IconColumn::make('is_enabled')
                    ->label('启用')
                    ->boolean(),
            ])
            ->filters([
                SelectFilter::make('category')
                    ->label('分类')
                    ->options([
                        'competitor_broker' => '竞争券商推广',
                        'scam_phishing' => '诈骗与钓鱼',
                        'impersonation' => '假冒官方客服',
                        'sensitive_keyword' => '其他敏感词',
                    ]),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListModerationKeywords::route('/'),
            'create' => CreateModerationKeyword::route('/create'),
            'edit' => EditModerationKeyword::route('/{record}/edit'),
        ];
    }
}
