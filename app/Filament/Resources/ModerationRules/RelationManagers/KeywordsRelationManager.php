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
use Illuminate\Database\Eloquent\Model;

class KeywordsRelationManager extends RelationManager
{
    protected static string $relationship = 'keywords';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('moderation.rule.keywords_relation.title');
    }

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
                    ->label(__('moderation.rule.keywords_relation.keyword_full'))
                    ->required()
                    ->maxLength(255),
                Select::make('match_type')
                    ->label(__('moderation.rule.keywords_relation.match_type'))
                    ->options([
                        'contains' => __('moderation.rule.match_types.contains'),
                        'domain' => __('moderation.rule.match_types.domain'),
                        'exact' => __('moderation.rule.match_types.exact'),
                        'regex' => __('moderation.rule.match_types.regex'),
                    ])
                    ->default('contains')
                    ->required(),
                Toggle::make('is_enabled')
                    ->label(__('moderation.rule.keywords_relation.is_enabled'))
                    ->default(true),
                Textarea::make('warning_message')
                    ->label(__('moderation.rule.keywords_relation.warning_message_optional'))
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
                    ->label(__('moderation.rule.keywords_relation.keyword'))
                    ->searchable(),
                TextColumn::make('match_type')
                    ->label(__('moderation.rule.keywords_relation.match_type'))
                    ->badge(),
                TextColumn::make('warning_message')
                    ->label(__('moderation.rule.keywords_relation.warning_message'))
                    ->limit(30)
                    ->placeholder(__('moderation.rule.keywords_relation.warning_placeholder')),
                IconColumn::make('is_enabled')
                    ->label(__('moderation.rule.keywords_relation.is_enabled'))
                    ->boolean(),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label(__('moderation.rule.keywords_relation.create'))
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
