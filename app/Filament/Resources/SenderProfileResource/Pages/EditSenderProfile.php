<?php

namespace App\Filament\Resources\SenderProfileResource\Pages;

use App\Filament\Resources\SenderProfileResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditSenderProfile extends EditRecord
{
    protected static string $resource = SenderProfileResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }
}
