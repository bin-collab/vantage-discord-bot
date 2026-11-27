<?php

namespace App\Filament\Resources\DiscordRoles\Pages;

use App\Filament\Resources\DiscordRoles\DiscordRoleResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListDiscordRoles extends ListRecords
{
    protected static string $resource = DiscordRoleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
