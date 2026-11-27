<?php

namespace App\Filament\Resources\ModerationAllowlists\Pages;

use App\Filament\Resources\ModerationAllowlists\ModerationAllowlistResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditModerationAllowlist extends EditRecord
{
    protected static string $resource = ModerationAllowlistResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
