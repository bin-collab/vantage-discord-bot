<?php

namespace App\Filament\Resources\ModerationRules\Pages;

use App\Filament\Resources\ModerationRules\ModerationRuleResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditModerationRule extends EditRecord
{
    protected static string $resource = ModerationRuleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
