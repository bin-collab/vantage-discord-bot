<?php

namespace App\Filament\Resources\PartnerLevels\Pages;

use App\Filament\Resources\PartnerLevels\PartnerLevelResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditPartnerLevel extends EditRecord
{
    protected static string $resource = PartnerLevelResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
