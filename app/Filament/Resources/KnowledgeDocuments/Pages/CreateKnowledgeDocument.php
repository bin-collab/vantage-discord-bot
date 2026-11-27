<?php

namespace App\Filament\Resources\KnowledgeDocuments\Pages;

use App\Filament\Resources\KnowledgeDocuments\KnowledgeDocumentResource;
use App\Models\KnowledgeDocument;
use App\Services\AI\DocumentChunkerService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Throwable;

class CreateKnowledgeDocument extends CreateRecord
{
    protected static string $resource = KnowledgeDocumentResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['uploaded_by'] = auth()->id();

        return $data;
    }

    protected function afterCreate(): void
    {
        /** @var KnowledgeDocument $record */
        $record = $this->record;

        try {
            $count = app(DocumentChunkerService::class)->indexDocument($record);
            Notification::make()->title("已创建并索引 {$count} 个片段")->success()->send();
        } catch (Throwable $exception) {
            Notification::make()->title('文档已保存，但自动索引失败')->body($exception->getMessage())->warning()->send();
        }
    }
}
