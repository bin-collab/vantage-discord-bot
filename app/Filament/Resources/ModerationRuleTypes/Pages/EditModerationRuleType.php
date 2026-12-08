<?php

namespace App\Filament\Resources\ModerationRuleTypes\Pages;

use App\Filament\Resources\ModerationRuleTypes\ModerationRuleTypeResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditModerationRuleType extends EditRecord
{
    protected static string $resource = ModerationRuleTypeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
