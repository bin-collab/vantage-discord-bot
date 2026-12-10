<?php

namespace App\Filament\Resources\ModerationAllowlists\Pages;

use App\Filament\Resources\ModerationAllowlists\ModerationAllowlistResource;
use Filament\Resources\Pages\CreateRecord;

class CreateModerationAllowlist extends CreateRecord
{
    protected static string $resource = ModerationAllowlistResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return ModerationAllowlistResource::normalizeFormDataForSave($data);
    }
}
