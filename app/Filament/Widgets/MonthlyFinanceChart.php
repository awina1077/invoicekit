<?php

namespace App\Filament\Widgets;

use App\Models\Expense;
use App\Models\Invoice;
use Filament\Support\RawJs;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;

class MonthlyFinanceChart extends ChartWidget
{
    use InteractsWithPageFilters;

    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $maxHeight = '320px';

    public function getHeading(): ?string
    {
        $year = $this->filters['year'] ?? now()->format('Y');

        return "Grafik Keuangan Bulanan ({$year})";
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        $year = (string) ($this->filters['year'] ?? now()->format('Y'));

        $incomes = array_fill(1, 12, 0.0);
        $expenses = array_fill(1, 12, 0.0);

        Invoice::query()
            ->where('status', 'paid')
            ->where('billing_month', 'like', "{$year}-%")
            ->get(['billing_month', 'total_amount'])
            ->each(function (Invoice $inv) use (&$incomes): void {
                $month = (int) substr((string) $inv->billing_month, 5, 2);
                if ($month >= 1 && $month <= 12) {
                    $incomes[$month] += (float) $inv->total_amount;
                }
            });

        Expense::query()
            ->where('status', 'paid')
            ->where('billing_month', 'like', "{$year}-%")
            ->get(['billing_month', 'total_amount'])
            ->each(function (Expense $exp) use (&$expenses): void {
                $month = (int) substr((string) $exp->billing_month, 5, 2);
                if ($month >= 1 && $month <= 12) {
                    $expenses[$month] += (float) $exp->total_amount;
                }
            });

        $profits = [];
        for ($m = 1; $m <= 12; $m++) {
            $profits[] = $incomes[$m] - $expenses[$m];
        }

        return [
            'datasets' => [
                [
                    'label' => 'Pemasukan (Lunas)',
                    'data' => array_values($incomes),
                    'backgroundColor' => 'rgba(16, 185, 129, 0.85)',
                    'borderColor' => '#10b981',
                    'borderRadius' => 6,
                ],
                [
                    'label' => 'Pengeluaran',
                    'data' => array_values($expenses),
                    'backgroundColor' => 'rgba(244, 63, 94, 0.8)',
                    'borderColor' => '#f43f5e',
                    'borderRadius' => 6,
                ],
                [
                    'type' => 'line',
                    'label' => 'Net Profit',
                    'data' => $profits,
                    'borderColor' => '#4f46e5',
                    'backgroundColor' => 'rgba(79, 70, 229, 0.15)',
                    'borderWidth' => 2.5,
                    'tension' => 0.35,
                    'fill' => false,
                ],
            ],
            'labels' => ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'],
        ];
    }

    protected function getOptions(): RawJs
    {
        return RawJs::make(<<<'JS'
            {
                responsive: true,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    tooltip: {
                        callbacks: {
                            label: (ctx) => {
                                const val = Number(ctx.parsed.y || 0);
                                const sign = val < 0 ? '-Rp ' : 'Rp ';
                                return `${ctx.dataset.label}: ${sign}${Math.abs(val).toLocaleString('id-ID')}`;
                            }
                        }
                    }
                },
                scales: {
                    y: {
                        ticks: {
                            callback: (value) => {
                                const v = Number(value || 0);
                                const abs = Math.abs(v);
                                const sign = v < 0 ? '-' : '';
                                if (abs >= 1000000000) return `${sign}Rp ${(abs / 1000000000).toLocaleString('id-ID', { maximumFractionDigits: 1 })} M`;
                                if (abs >= 1000000) return `${sign}Rp ${(abs / 1000000).toLocaleString('id-ID', { maximumFractionDigits: 1 })} jt`;
                                if (abs >= 1000) return `${sign}Rp ${(abs / 1000).toLocaleString('id-ID', { maximumFractionDigits: 0 })} rb`;
                                return `${sign}Rp ${abs.toLocaleString('id-ID')}`;
                            }
                        }
                    }
                }
            }
        JS);
    }
}
