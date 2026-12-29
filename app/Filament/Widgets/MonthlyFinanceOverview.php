<?php

namespace App\Filament\Widgets;

use App\Models\Expense;
use App\Models\Invoice;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class MonthlyFinanceOverview extends BaseWidget
{
    use InteractsWithPageFilters;

    protected static ?int $sort = 1;

    protected function getStats(): array
    {
        $year = $this->filters['year'] ?? now()->format('Y');
        $month = $this->filters['month'] ?? now()->format('m');
        $selectedMonth = sprintf('%s-%02d', $year, (int) $month);

        $totalIncome = (float) Invoice::query()
            ->where('billing_month', $selectedMonth)
            ->where('status', 'paid')
            ->sum('total_amount');

        $totalExpense = (float) Expense::query()
            ->where('billing_month', $selectedMonth)
            ->where('status', 'paid')
            ->sum('total_amount');

        $netProfit = $totalIncome - $totalExpense;

        $outstandingQuery = Invoice::query()
            ->where('billing_month', $selectedMonth)
            ->whereIn('status', ['sent', 'overdue']);
        $outstanding = (float) (clone $outstandingQuery)->sum('total_amount');
        $unpaidCount = (clone $outstandingQuery)->count();

        $draftQuery = Invoice::query()
            ->where('billing_month', $selectedMonth)
            ->where('status', 'draft');
        $draftTotal = (float) (clone $draftQuery)->sum('total_amount');
        $draftCount = (clone $draftQuery)->count();

        $formatIdr = static function (float $amount): string {
            $prefix = $amount < 0 ? '-Rp ' : 'Rp ';

            return $prefix . number_format(abs($amount), 0, ',', '.');
        };

        return [
            Stat::make('Total Pemasukan', $formatIdr($totalIncome))
                ->description("Invoice lunas ({$selectedMonth})")
                ->descriptionIcon('heroicon-m-arrow-trending-up')
                ->color('success'),

            Stat::make('Outstanding (Sent)', $formatIdr($outstanding))
                ->description("{$unpaidCount} tagihan belum lunas ({$selectedMonth})")
                ->descriptionIcon('heroicon-m-clock')
                ->color('info'),

            Stat::make('Draft Invoices', $formatIdr($draftTotal))
                ->description("{$draftCount} invoice draft ({$selectedMonth})")
                ->descriptionIcon('heroicon-m-document-text')
                ->color('gray'),

            Stat::make('Net Profit Bulanan', $formatIdr($netProfit))
                ->description("Pengeluaran lunas: {$formatIdr($totalExpense)}")
                ->descriptionIcon($netProfit >= 0 ? 'heroicon-m-banknotes' : 'heroicon-m-exclamation-triangle')
                ->color($netProfit >= 0 ? 'primary' : 'warning'),
        ];
    }
}
