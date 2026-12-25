<?php

namespace App\Filament\Resources\SenderProfileResource\Pages;

use App\Filament\Resources\SenderProfileResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListSenderProfiles extends ListRecords
{
    protected static string $resource = SenderProfileResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }
}
