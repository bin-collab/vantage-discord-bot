<?php

namespace App\Filament\Resources\KnowledgeDocuments;

use App\Enums\AdminNavigationGroup;
use App\Filament\Resources\KnowledgeDocuments\Pages\CreateKnowledgeDocument;
use App\Filament\Resources\KnowledgeDocuments\Pages\EditKnowledgeDocument;
use App\Filament\Resources\KnowledgeDocuments\Pages\ListKnowledgeDocuments;
use App\Models\KnowledgeDocument;
use App\Services\AI\DocumentChunkerService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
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
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Throwable;
use UnitEnum;

class KnowledgeDocumentResource extends Resource
{
    protected static ?string $model = KnowledgeDocument::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::AiFaq;

    protected static ?int $navigationSort = 2;

    public static function getNavigationLabel(): string
    {
        return __('ai.document.nav_label');
    }

    public static function getModelLabel(): string
    {
        return __('ai.document.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('ai.document.plural_label');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('ai.document.sections.info'))
                    ->columns(2)
                    ->schema([
                        Select::make('knowledge_base_id')
                            ->label(__('ai.document.fields.knowledge_base'))
                            ->relationship('knowledgeBase', 'name')
                            ->required()
                            ->preload(),
                        TextInput::make('title')
                            ->label(__('ai.document.fields.title'))
                            ->required()
                            ->maxLength(255),
                        Select::make('file_type')
                            ->label(__('ai.document.fields.file_type'))
                            ->options([
                                'manual' => __('ai.document.file_types.manual'),
                                'md' => __('ai.document.file_types.md'),
                                'txt' => __('ai.document.file_types.txt'),
                                'docx' => __('ai.document.file_types.docx'),
                                'pdf' => __('ai.document.file_types.pdf'),
                            ])
                            ->default('manual')
                            ->required(),
                        TextInput::make('version')
                            ->label(__('ai.document.fields.version'))
                            ->numeric()
                            ->default(1)
                            ->required(),
                        Toggle::make('is_approved')
                            ->label(__('ai.document.fields.is_approved'))
                            ->helperText(__('ai.document.fields.is_approved_help'))
                            ->default(true),
                    ]),
                Section::make(__('ai.document.sections.content'))
                    ->schema([
                        FileUpload::make('file_path')
                            ->label(__('ai.document.fields.file_upload'))
                            ->disk('local')
                            ->directory('knowledge-documents')
                            ->acceptedFileTypes([
                                'text/plain',
                                'text/markdown',
                                'application/pdf',
                                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                            ])
                            ->maxSize(10240)
                            ->live()
                            ->afterStateUpdated(function (mixed $state, callable $set): void {
                                $file = is_array($state) ? reset($state) : $state;
                                if (! $file) {
                                    return;
                                }

                                $absolutePath = null;
                                $extension = null;

                                if ($file instanceof TemporaryUploadedFile) {
                                    $absolutePath = $file->getRealPath() ?: null;
                                    $extension = strtolower($file->getClientOriginalExtension());
                                } elseif (is_string($file) && Storage::disk('local')->exists($file)) {
                                    $absolutePath = Storage::disk('local')->path($file);
                                    $extension = strtolower(pathinfo($absolutePath, PATHINFO_EXTENSION));
                                }

                                if ($absolutePath === null || ! is_file($absolutePath)) {
                                    return;
                                }

                                if (in_array($extension, ['txt', 'md', 'docx', 'pdf'], true)) {
                                    $set('file_type', $extension);
                                }

                                try {
                                    $extracted = app(DocumentChunkerService::class)->extractTextFromPath($absolutePath, $extension);
                                    $set('raw_content', $extracted);
                                    Notification::make()
                                        ->title(__('ai.document.notifications.extracted'))
                                        ->success()
                                        ->send();
                                } catch (Throwable $exception) {
                                    Notification::make()
                                        ->title(__('ai.document.notifications.extract_failed'))
                                        ->body($exception->getMessage())
                                        ->warning()
                                        ->send();
                                }
                            }),
                        Textarea::make('raw_content')
                            ->label(__('ai.document.fields.raw_content'))
                            ->helperText(__('ai.document.fields.raw_content_help'))
                            ->rows(10),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('title')
                    ->label(__('ai.document.fields.title_short'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('knowledgeBase.name')
                    ->label(__('ai.document.fields.knowledge_base_short'))
                    ->badge(),
                TextColumn::make('file_type')
                    ->label(__('ai.document.fields.type_short'))
                    ->badge(),
                TextColumn::make('chunks_count')
                    ->label(__('ai.document.fields.chunks_count'))
                    ->counts('chunks'),
                TextColumn::make('processing_status')
                    ->label(__('ai.document.fields.processing_status'))
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'indexed' => 'success',
                        'failed' => 'danger',
                        default => 'warning',
                    }),
                IconColumn::make('is_approved')
                    ->label(__('ai.document.fields.approved_short'))
                    ->boolean(),
                TextColumn::make('updated_at')
                    ->label(__('ai.document.fields.updated_at'))
                    ->dateTime('Y-m-d H:i')
                    ->sortable(),
            ])
            ->filters([
                TernaryFilter::make('is_approved')
                    ->label(__('ai.document.fields.approved_filter')),
            ])
            ->recordActions([
                Action::make('reindex')
                    ->label(__('ai.document.actions.reindex'))
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->visible(fn (KnowledgeDocument $record): bool => auth()->user()?->can('update', $record) ?? false)
                    ->action(function (KnowledgeDocument $record): void {
                        try {
                            $chunks = app(DocumentChunkerService::class)->indexDocument($record);
                            Notification::make()->title(__('ai.document.notifications.reindexed', ['count' => $chunks]))->success()->send();
                        } catch (Throwable $exception) {
                            Notification::make()->title(__('ai.document.notifications.reindex_failed'))->body($exception->getMessage())->danger()->send();
                        }
                    }),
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
            'index' => ListKnowledgeDocuments::route('/'),
            'create' => CreateKnowledgeDocument::route('/create'),
            'edit' => EditKnowledgeDocument::route('/{record}/edit'),
        ];
    }
}
