<?php

namespace App\Filament\Resources\PartnerLevels\Pages;

use App\Filament\Resources\PartnerLevels\PartnerLevelResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListPartnerLevels extends ListRecords
{
    protected static string $resource = PartnerLevelResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
