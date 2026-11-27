<?php

namespace App\Filament\Resources\ModerationKeywords\Pages;

use App\Filament\Resources\ModerationKeywords\ModerationKeywordResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListModerationKeywords extends ListRecords
{
    protected static string $resource = ModerationKeywordResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
