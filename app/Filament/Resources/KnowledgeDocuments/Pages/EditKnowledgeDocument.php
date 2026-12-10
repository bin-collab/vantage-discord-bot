<?php

namespace App\Filament\Resources\KnowledgeDocuments\Pages;

use App\Filament\Resources\KnowledgeDocuments\KnowledgeDocumentResource;
use App\Models\KnowledgeDocument;
use App\Services\AI\DocumentChunkerService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Throwable;

class EditKnowledgeDocument extends EditRecord
{
    protected static string $resource = KnowledgeDocumentResource::class;

    protected function afterSave(): void
    {
        /** @var KnowledgeDocument $record */
        $record = $this->record;

        try {
            $count = app(DocumentChunkerService::class)->indexDocument($record);
            $record->refresh();
            $this->refreshFormData(['raw_content', 'processing_status', 'processing_error']);
            Notification::make()->title("已更新并重建 {$count} 个片段")->success()->send();
        } catch (Throwable $exception) {
            Notification::make()->title('文档已保存，但索引失败')->body($exception->getMessage())->warning()->send();
        }
    }
}
