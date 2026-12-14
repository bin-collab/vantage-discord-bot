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
            Notification::make()->title(__('ai.document.notifications.created_indexed', ['count' => $count]))->success()->send();
        } catch (Throwable $exception) {
            Notification::make()->title(__('ai.document.notifications.saved_auto_index_failed'))->body($exception->getMessage())->warning()->send();
        }
    }
}
