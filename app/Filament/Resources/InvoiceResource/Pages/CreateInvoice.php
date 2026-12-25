<?php

namespace App\Filament\Resources\InvoiceResource\Pages;

use App\Filament\Resources\InvoiceResource;
use Filament\Resources\Pages\CreateRecord;

class CreateInvoice extends CreateRecord
{
    protected static string $resource = InvoiceResource::class;

    public function saveWithStatus(string $status, bool $downloadPdf = false): mixed
    {
        $this->data['status'] = $status;
        $this->create();

        if ($downloadPdf && $this->record) {
            return redirect()->route('invoices.pdf.download', $this->record);
        }

        return null;
    }

    protected function getFormActions(): array
    {
        return [];
    }
}
