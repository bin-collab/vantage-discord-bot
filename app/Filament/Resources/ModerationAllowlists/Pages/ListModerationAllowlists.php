<?php

namespace App\Filament\Resources\ModerationAllowlists\Pages;

use App\Filament\Resources\ModerationAllowlists\ModerationAllowlistResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListModerationAllowlists extends ListRecords
{
    protected static string $resource = ModerationAllowlistResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
