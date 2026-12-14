<?php

namespace App\Filament\Resources\KnowledgeBases;

use App\Enums\AdminNavigationGroup;
use App\Filament\Resources\KnowledgeBases\Pages\CreateKnowledgeBase;
use App\Filament\Resources\KnowledgeBases\Pages\EditKnowledgeBase;
use App\Filament\Resources\KnowledgeBases\Pages\ListKnowledgeBases;
use App\Models\KnowledgeBase;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class KnowledgeBaseResource extends Resource
{
    protected static ?string $model = KnowledgeBase::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::AiFaq;

    protected static ?int $navigationSort = 1;

    public static function getNavigationLabel(): string
    {
        return __('ai.knowledge_base.nav_label');
    }

    public static function getModelLabel(): string
    {
        return __('ai.knowledge_base.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('ai.knowledge_base.plural_label');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('ai.knowledge_base.sections.settings'))
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label(__('ai.knowledge_base.fields.name'))
                            ->required()
                            ->maxLength(255),
                        Toggle::make('is_active')
                            ->label(__('ai.knowledge_base.fields.is_active'))
                            ->default(true),
                        Textarea::make('description')
                            ->label(__('ai.knowledge_base.fields.description'))
                            ->columnSpanFull()
                            ->rows(2),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label(__('ai.knowledge_base.fields.name'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('documents_count')
                    ->label(__('ai.knowledge_base.fields.documents_count'))
                    ->counts('documents'),
                IconColumn::make('is_active')
                    ->label(__('ai.knowledge_base.fields.is_active'))
                    ->boolean(),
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
            'index' => ListKnowledgeBases::route('/'),
            'create' => CreateKnowledgeBase::route('/create'),
            'edit' => EditKnowledgeBase::route('/{record}/edit'),
        ];
    }
}
