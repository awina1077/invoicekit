<?php

namespace App\Filament\Resources\InvoiceResource\Pages;

use App\Filament\Resources\InvoiceResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\HtmlString;

class EditInvoice extends EditRecord
{
    protected static string $resource = InvoiceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('preview_pdf')
                ->label('Preview PDF')
                ->icon('heroicon-o-eye')
                ->color('gray')
                ->modalHeading(fn (): string => "Preview PDF — {$this->record->invoice_number}")
                ->modalWidth('5xl')
                ->modalSubmitAction(false)
                ->modalCancelActionLabel('Tutup')
                ->modalContent(fn (): HtmlString => new HtmlString(
                    '<div style="display:flex; justify-content:flex-end; gap:8px; margin-bottom:10px; flex-wrap:wrap;">'
                    . '<a href="' . e(route('invoices.print', $this->record)) . '" target="_blank" style="display:inline-flex; align-items:center; gap:6px; padding:7px 14px; border-radius:8px; background:#2563eb; color:#ffffff; font-size:12px; font-weight:600; text-decoration:none;">Print A4</a>'
                    . '<a href="' . e(route('invoices.print', ['invoice' => $this->record, 'download' => 'png'])) . '" target="_blank" style="display:inline-flex; align-items:center; gap:6px; padding:7px 14px; border-radius:8px; background:#10b981; color:#ffffff; font-size:12px; font-weight:600; text-decoration:none;">Download Image (PNG)</a>'
                    . '<a href="' . e(route('invoices.pdf.download', $this->record)) . '" target="_blank" style="display:inline-flex; align-items:center; gap:6px; padding:7px 14px; border-radius:8px; background:#0f172a; color:#ffffff; font-size:12px; font-weight:600; text-decoration:none;">Download PDF</a>'
                    . '</div>'
                    . '<iframe src="' . e(route('invoices.pdf.preview', $this->record)) . '" style="width:100%; height:75vh; border:none;"></iframe>'
                )),
            Actions\Action::make('print_a4')
                ->label('Print A4')
                ->icon('heroicon-o-printer')
                ->color('info')
                ->url(fn (): string => route('invoices.print', $this->record))
                ->openUrlInNewTab(),
            Actions\Action::make('download_pdf')
                ->label('Download PDF')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('success')
                ->url(fn (): string => route('invoices.pdf.download', $this->record))
                ->openUrlInNewTab(),
            Actions\DeleteAction::make(),
        ];
    }

    public function saveChanges(bool $downloadPdf = false): mixed
    {
        $this->save();

        if ($downloadPdf) {
            return redirect()->route('invoices.pdf.download', $this->record);
        }

        return null;
    }

    public function saveWithStatus(string $status, bool $downloadPdf = false): mixed
    {
        $this->data['status'] = $status;
        $this->save();

        if ($downloadPdf) {
            return redirect()->route('invoices.pdf.download', $this->record);
        }

        return null;
    }

    protected function getFormActions(): array
    {
        return [];
    }
}
