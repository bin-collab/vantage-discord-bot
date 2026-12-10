<?php

namespace App\Filament\Resources\KnowledgeDocuments;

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

    protected static string|UnitEnum|null $navigationGroup = 'AI 助理与 FAQ';

    protected static ?string $navigationLabel = '知识库文档';

    protected static ?string $modelLabel = '知识文档';

    protected static ?string $pluralModelLabel = '知识库文档';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('文档信息')
                    ->columns(2)
                    ->schema([
                        Select::make('knowledge_base_id')
                            ->label('所属知识库')
                            ->relationship('knowledgeBase', 'name')
                            ->required()
                            ->preload(),
                        TextInput::make('title')
                            ->label('文档标题')
                            ->required()
                            ->maxLength(255),
                        Select::make('file_type')
                            ->label('内容来源类型')
                            ->options([
                                'manual' => '手动录入 FAQ',
                                'md' => 'Markdown (.md)',
                                'txt' => '纯文本 (.txt)',
                                'docx' => 'Word (.docx)',
                                'pdf' => 'PDF (.pdf)',
                            ])
                            ->default('manual')
                            ->required(),
                        TextInput::make('version')
                            ->label('版本号')
                            ->numeric()
                            ->default(1)
                            ->required(),
                        Toggle::make('is_approved')
                            ->label('已批准对外问答')
                            ->helperText('只有已批准且完成索引的文档才会用于 AI FAQ 检索回答。')
                            ->default(true),
                    ]),
                Section::make('文档正文或文件上传')
                    ->schema([
                        FileUpload::make('file_path')
                            ->label('上传知识库文件 (TXT / MD / DOCX / PDF)')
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
                                        ->title('已提取文件正文，可直接预览或补充编辑')
                                        ->success()
                                        ->send();
                                } catch (Throwable $exception) {
                                    Notification::make()
                                        ->title('文件文本提取失败')
                                        ->body($exception->getMessage())
                                        ->warning()
                                        ->send();
                                }
                            }),
                        Textarea::make('raw_content')
                            ->label('FAQ / 文档正文 (可直接粘贴或编辑)')
                            ->helperText('上传文件后会自动提取正文到此框中；你可以在此直接补充或修改文字，保存时将以本框内容为准进行索引。')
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
                    ->label('标题')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('knowledgeBase.name')
                    ->label('知识库')
                    ->badge(),
                TextColumn::make('file_type')
                    ->label('类型')
                    ->badge(),
                TextColumn::make('chunks_count')
                    ->label('分片数')
                    ->counts('chunks'),
                TextColumn::make('processing_status')
                    ->label('索引状态')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'indexed' => 'success',
                        'failed' => 'danger',
                        default => 'warning',
                    }),
                IconColumn::make('is_approved')
                    ->label('已批准')
                    ->boolean(),
                TextColumn::make('updated_at')
                    ->label('更新时间')
                    ->dateTime('Y-m-d H:i')
                    ->sortable(),
            ])
            ->filters([
                TernaryFilter::make('is_approved')
                    ->label('批准状态'),
            ])
            ->recordActions([
                Action::make('reindex')
                    ->label('重新索引')
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->visible(fn (KnowledgeDocument $record): bool => auth()->user()?->can('update', $record) ?? false)
                    ->action(function (KnowledgeDocument $record): void {
                        try {
                            $chunks = app(DocumentChunkerService::class)->indexDocument($record);
                            Notification::make()->title("索引成功（生成 {$chunks} 个知识片段）")->success()->send();
                        } catch (Throwable $exception) {
                            Notification::make()->title('索引失败')->body($exception->getMessage())->danger()->send();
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
