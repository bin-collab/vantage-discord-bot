<?php

namespace App\Filament\Resources\ModerationKeywords\Pages;

use App\Filament\Resources\ModerationKeywords\ModerationKeywordResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditModerationKeyword extends EditRecord
{
    protected static string $resource = ModerationKeywordResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
