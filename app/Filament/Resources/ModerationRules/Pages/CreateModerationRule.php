<?php

namespace App\Filament\Resources\ModerationRules\Pages;

use App\Filament\Resources\ModerationRules\ModerationRuleResource;
use App\Models\ModerationRule;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;

class CreateModerationRule extends CreateRecord
{
    protected static string $resource = ModerationRuleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->getCreateFormAction()
                ->submit(null)
                ->action('create'),
            $this->getCancelFormAction(),
        ];
    }

    protected function getFormActions(): array
    {
        return [];
    }

    protected function afterCreate(): void
    {
        /** @var ModerationRule $rule */
        $rule = $this->record;
        $count = ModerationRuleResource::syncBulkKeywords($rule, $this->form->getRawState());

        if ($count > 0) {
            Notification::make()
                ->title(__('moderation.rule.notifications.bulk_synced', ['count' => $count]))
                ->success()
                ->send();
        }
    }
}
