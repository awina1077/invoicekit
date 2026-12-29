<?php

namespace App\Filament\Resources\ClientResource\Widgets;

use App\Models\Client;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Model;

class ClientStatsOverview extends BaseWidget
{
    public ?Model $record = null;

    protected function getStats(): array
    {
        if (! $this->record instanceof Client) {
            return [];
        }

        $totalInvoices = $this->record->invoices()->count();
        $totalPaid = (float) $this->record->invoices()->where('status', 'paid')->sum('total_amount');
        $totalUnpaid = (float) $this->record->invoices()->where('status', 'sent')->sum('total_amount');

        $formatIdr = static fn (float $amount): string => 'Rp ' . number_format($amount, 0, ',', '.');

        return [
            Stat::make('Total Invoice', (string) $totalInvoices)
                ->description('Semua invoice milik klien ini')
                ->descriptionIcon('heroicon-m-document-text')
                ->color('gray'),

            Stat::make('Total Lunas', $formatIdr($totalPaid))
                ->description('Akumulasi invoice berstatus Lunas')
                ->descriptionIcon('heroicon-m-check-circle')
                ->color('success'),

            Stat::make('Total Belum Lunas', $formatIdr($totalUnpaid))
                ->description('Invoice berstatus Terkirim (Sent)')
                ->descriptionIcon('heroicon-m-clock')
                ->color('info'),
        ];
    }
}
