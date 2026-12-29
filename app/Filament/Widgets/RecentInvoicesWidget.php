<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\InvoiceResource;
use App\Models\Invoice;
use Filament\Notifications\Notification;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Support\HtmlString;

class RecentInvoicesWidget extends BaseWidget
{
    use InteractsWithPageFilters;

    protected static ?int $sort = 5;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'Invoice Terbaru';

    public function table(Table $table): Table
    {
        $year = $this->filters['year'] ?? now()->format('Y');
        $month = $this->filters['month'] ?? now()->format('m');
        $selectedMonth = sprintf('%s-%02d', $year, (int) $month);

        return $table
            ->query(
                Invoice::query()
                    ->where('billing_month', $selectedMonth)
                    ->with(['client'])
                    ->latest('id')
                    ->limit(6)
            )
            ->emptyStateHeading("Belum ada invoice untuk periode {$selectedMonth}.")
            ->paginated(false)
            ->columns([
                Tables\Columns\TextColumn::make('invoice_number')
                    ->label('No. Invoice')
                    ->weight('bold'),
                Tables\Columns\TextColumn::make('client.name')
                    ->label('Klien'),
                Tables\Columns\TextColumn::make('billing_month')
                    ->label('Bulan'),
                Tables\Columns\TextColumn::make('total_amount')
                    ->label('Total')
                    ->formatStateUsing(fn ($state, Invoice $record): string => ($record->currency ?: 'IDR') === 'USD'
                        ? '$' . number_format((float) $state, 2, '.', ',')
                        : 'Rp ' . number_format((float) $state, 0, ',', '.')),
                Tables\Columns\TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'draft' => 'Draft',
                        'sent' => 'Terkirim',
                        'paid' => 'Lunas',
                        'overdue' => 'Jatuh Tempo',
                        'cancelled' => 'Dibatalkan',
                        default => $state,
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'draft' => 'gray',
                        'sent' => 'info',
                        'paid' => 'success',
                        'overdue' => 'danger',
                        'cancelled' => 'warning',
                        default => 'gray',
                    }),
            ])
            ->actions([
                Tables\Actions\Action::make('preview_pdf')
                    ->label('Preview PDF')
                    ->icon('heroicon-o-eye')
                    ->color('primary')
                    ->modalHeading(fn (Invoice $record): string => "Preview PDF — {$record->invoice_number}")
                    ->modalWidth('5xl')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Tutup')
                    ->modalContent(fn (Invoice $record): HtmlString => new HtmlString(
                        '<div style="display:flex; justify-content:flex-end; gap:8px; margin-bottom:10px; flex-wrap:wrap;">'
                        . '<a href="' . e(route('invoices.print', $record)) . '" target="_blank" style="display:inline-flex; align-items:center; gap:6px; padding:7px 14px; border-radius:8px; background:#2563eb; color:#ffffff; font-size:12px; font-weight:600; text-decoration:none;">Print A4</a>'
                        . '<a href="' . e(route('invoices.print', ['invoice' => $record, 'download' => 'png'])) . '" target="_blank" style="display:inline-flex; align-items:center; gap:6px; padding:7px 14px; border-radius:8px; background:#10b981; color:#ffffff; font-size:12px; font-weight:600; text-decoration:none;">Download Image (PNG)</a>'
                        . '<a href="' . e(route('invoices.pdf.download', $record)) . '" target="_blank" style="display:inline-flex; align-items:center; gap:6px; padding:7px 14px; border-radius:8px; background:#0f172a; color:#ffffff; font-size:12px; font-weight:600; text-decoration:none;">Download PDF</a>'
                        . '</div>'
                        . '<iframe src="' . e(route('invoices.pdf.preview', $record)) . '" style="width:100%; height:75vh; border:none;"></iframe>'
                    )),
                Tables\Actions\Action::make('edit')
                    ->label('Edit')
                    ->icon('heroicon-o-pencil-square')
                    ->color('gray')
                    ->url(fn (Invoice $record): string => InvoiceResource::getUrl('edit', ['record' => $record])),
                Tables\Actions\Action::make('toggle_paid')
                    ->label(fn (Invoice $record): string => $record->status === 'paid' ? 'Batal Lunas' : 'Tandai Lunas')
                    ->color(fn (Invoice $record): string => $record->status === 'paid' ? 'gray' : 'success')
                    ->action(function (Invoice $record): void {
                        $record->update([
                            'status' => $record->status === 'paid' ? 'sent' : 'paid',
                        ]);

                        Notification::make()
                            ->title("{$record->invoice_number} → " . strtoupper($record->status))
                            ->success()
                            ->send();
                    }),
            ]);
    }
}
