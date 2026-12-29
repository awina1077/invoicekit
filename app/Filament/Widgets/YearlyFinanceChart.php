<?php

namespace App\Filament\Widgets;

use App\Models\Expense;
use App\Models\Invoice;
use Filament\Support\RawJs;
use Filament\Widgets\ChartWidget;

class YearlyFinanceChart extends ChartWidget
{
    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'Grafik Keuangan Tahunan';

    protected static ?string $maxHeight = '300px';

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        $incomesByYear = [];
        $expensesByYear = [];

        Invoice::query()
            ->where('status', 'paid')
            ->get(['billing_month', 'total_amount'])
            ->each(function (Invoice $inv) use (&$incomesByYear): void {
                $year = substr((string) $inv->billing_month, 0, 4);
                if (ctype_digit($year) && strlen($year) === 4) {
                    $incomesByYear[$year] = ($incomesByYear[$year] ?? 0.0) + (float) $inv->total_amount;
                }
            });

        Expense::query()
            ->where('status', 'paid')
            ->get(['billing_month', 'total_amount'])
            ->each(function (Expense $exp) use (&$expensesByYear): void {
                $year = substr((string) $exp->billing_month, 0, 4);
                if (ctype_digit($year) && strlen($year) === 4) {
                    $expensesByYear[$year] = ($expensesByYear[$year] ?? 0.0) + (float) $exp->total_amount;
                }
            });

        $currentYear = now()->format('Y');
        $years = collect(array_keys($incomesByYear))
            ->merge(array_keys($expensesByYear))
            ->push($currentYear)
            ->unique()
            ->sort()
            ->values()
            ->all();

        $incomes = [];
        $expenses = [];
        $profits = [];

        foreach ($years as $year) {
            $inc = $incomesByYear[$year] ?? 0.0;
            $exp = $expensesByYear[$year] ?? 0.0;
            $incomes[] = $inc;
            $expenses[] = $exp;
            $profits[] = $inc - $exp;
        }

        $hasExpenses = array_sum($expenses) > 0;

        $datasets = [
            [
                'label' => 'Pemasukan',
                'data' => $incomes,
                'backgroundColor' => 'rgba(16, 185, 129, 0.85)',
                'borderColor' => '#10b981',
                'borderRadius' => 6,
            ],
        ];

        if ($hasExpenses) {
            $datasets[] = [
                'label' => 'Pengeluaran',
                'data' => $expenses,
                'backgroundColor' => 'rgba(244, 63, 94, 0.8)',
                'borderColor' => '#f43f5e',
                'borderRadius' => 6,
            ];

            $datasets[] = [
                'label' => 'Net Profit',
                'data' => $profits,
                'backgroundColor' => 'rgba(79, 70, 229, 0.85)',
                'borderColor' => '#4f46e5',
                'borderRadius' => 6,
            ];
        }

        return [
            'datasets' => $datasets,
            'labels' => $years,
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
                        beginAtZero: true,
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
