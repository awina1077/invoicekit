<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\InvoiceResource;
use App\Models\Invoice;
use Filament\Notifications\Notification;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;

class RecentInvoicesWidget extends BaseWidget
{
    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'Invoice Terbaru';

    public function table(Table $table): Table
    {
        return $table
            ->query(
                Invoice::query()
                    ->with(['client', 'project'])
                    ->latest('id')
                    ->limit(6)
            )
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
                    ->money(fn (Invoice $record): string => $record->currency ?: 'IDR'),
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
                    ->url(fn (Invoice $record): string => route('invoices.pdf.preview', $record))
                    ->openUrlInNewTab(),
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
