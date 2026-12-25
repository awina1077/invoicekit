<?php

namespace App\Filament\Widgets;

use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Project;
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

        $outstanding = (float) Invoice::query()
            ->where('billing_month', $selectedMonth)
            ->whereIn('status', ['sent', 'overdue'])
            ->sum('total_amount');

        $openInvoicesCount = Invoice::query()
            ->where('billing_month', $selectedMonth)
            ->whereIn('status', ['draft', 'sent', 'overdue'])
            ->count();

        $unbilledPipeline = (float) Project::query()
            ->where('type', 'one_off')
            ->where('status', 'active')
            ->withSum(['invoices as paid_sum' => fn ($q) => $q->where('status', 'paid')], 'total_amount')
            ->get()
            ->sum(fn (Project $p): float => max(0, (float) ($p->contract_value ?? 0) - (float) ($p->paid_sum ?? 0)));

        $formatIdr = static function (float $amount): string {
            $prefix = $amount < 0 ? '-Rp ' : 'Rp ';

            return $prefix . number_format(abs($amount), 0, ',', '.');
        };

        return [
            Stat::make('Total Pemasukan', $formatIdr($totalIncome))
                ->description("Periode {$selectedMonth} • {$openInvoicesCount} tagihan belum lunas")
                ->descriptionIcon('heroicon-m-arrow-trending-up')
                ->color('success'),

            Stat::make('Outstanding (Sent)', $formatIdr($outstanding))
                ->description("Menunggu pembayaran ({$selectedMonth})")
                ->descriptionIcon('heroicon-m-clock')
                ->color('info'),

            Stat::make('Unbilled Pipeline', $formatIdr($unbilledPipeline))
                ->description('Sisa kontrak proyek one-off aktif')
                ->descriptionIcon('heroicon-m-briefcase')
                ->color('primary'),

            Stat::make('Net Profit Bulanan', $formatIdr($netProfit))
                ->description("Pengeluaran lunas: {$formatIdr($totalExpense)}")
                ->descriptionIcon($netProfit >= 0 ? 'heroicon-m-banknotes' : 'heroicon-m-exclamation-triangle')
                ->color($netProfit >= 0 ? 'primary' : 'warning'),
        ];
    }
}
