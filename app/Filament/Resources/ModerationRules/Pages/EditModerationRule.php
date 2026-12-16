<?php

namespace App\Filament\Resources\ModerationRules\Pages;

use App\Enums\ModerationRuleType;
use App\Filament\Resources\ModerationRules\ModerationRuleResource;
use App\Models\ModerationKeyword;
use App\Models\ModerationRule;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditModerationRule extends EditRecord
{
    protected static string $resource = ModerationRuleResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $conditions = is_array($data['conditions_json'] ?? null) ? $data['conditions_json'] : [];
        if (! array_key_exists('scope_type', $conditions)) {
            $conditions['scope_type'] = 'global';
            $data['conditions_json'] = $conditions;
        }
        if (! array_key_exists('spam_flood_enabled', $conditions) && ($data['rule_type'] ?? null) === ModerationRuleType::SpamFlood->value) {
            $conditions['spam_flood_enabled'] = true;
            $data['conditions_json'] = $conditions;
        }

        return $data;
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->getSaveFormAction()
                ->submit(null)
                ->action('save'),
            $this->getCancelFormAction(),
            DeleteAction::make(),
        ];
    }

    protected function getFormActions(): array
    {
        return [];
    }

    protected function afterSave(): void
    {
        /** @var ModerationRule $rule */
        $rule = $this->record;

        ModerationKeyword::query()
            ->where('rule_id', $rule->getKey())
            ->where('category', '!=', (string) $rule->rule_type)
            ->update(['category' => (string) $rule->rule_type]);

        $count = ModerationRuleResource::syncBulkKeywords($rule, $this->form->getRawState());

        if ($count > 0) {
            $this->data['bulk_keywords'] = null;
            $this->data['bulk_warning_message'] = null;
            $this->dispatch('refreshKeywordsRelationManager');

            Notification::make()
                ->title(__('moderation.rule.notifications.bulk_synced', ['count' => $count]))
                ->success()
                ->send();
        }
    }
}
