<?php

namespace App\Filament\Resources\RecurringScheduleResource\Pages;

use App\Filament\Resources\RecurringScheduleResource;
use App\Models\Invoice;
use Filament\Resources\Pages\CreateRecord;

class CreateRecurringSchedule extends CreateRecord
{
    protected static string $resource = RecurringScheduleResource::class;

    public function mount(): void
    {
        parent::mount();

        $sourceInvoiceId = request()->query('source_invoice_id');
        if (! $sourceInvoiceId) {
            return;
        }

        $invoice = Invoice::query()->with('items')->find($sourceInvoiceId);
        if (! $invoice) {
            return;
        }

        $this->form->fill(RecurringScheduleResource::mapInvoiceToScheduleData($invoice));
    }
}
