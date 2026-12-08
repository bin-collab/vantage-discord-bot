<?php

namespace App\Filament\Resources\ModerationRules\RelationManagers;

use App\Models\ModerationRule;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class KeywordsRelationManager extends RelationManager
{
    protected static string $relationship = 'keywords';

    protected static ?string $title = '已关联敏感词 / 域名';

    /**
     * @var array<string, string>
     */
    protected $listeners = [
        'refreshKeywordsRelationManager' => '$refresh',
    ];

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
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
                Textarea::make('warning_message')
                    ->label('自定义回复文案（可选）')
                    ->rows(2)
                    ->columnSpanFull(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('keyword')
                    ->label('关键词 / 域名')
                    ->searchable(),
                TextColumn::make('match_type')
                    ->label('匹配模式')
                    ->badge(),
                TextColumn::make('warning_message')
                    ->label('自定义回复')
                    ->limit(30)
                    ->placeholder('使用类型/系统默认'),
                IconColumn::make('is_enabled')
                    ->label('启用')
                    ->boolean(),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('新增词条')
                    ->mutateDataUsing(function (array $data): array {
                        /** @var ModerationRule $rule */
                        $rule = $this->getOwnerRecord();
                        $data['category'] = (string) $rule->rule_type;
                        $data['created_by'] = auth()->id();

                        return $data;
                    }),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }
}
