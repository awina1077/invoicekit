<?php

namespace App\Filament\Resources\RecurringScheduleResource\Pages;

use App\Filament\Resources\RecurringScheduleResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListRecurringSchedules extends ListRecords
{
    protected static string $resource = RecurringScheduleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }
}
