<?php

namespace App\Filament\Pages;

use App\Models\Expense;
use App\Models\Invoice;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Form;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;

class Dashboard extends BaseDashboard
{
    use HasFiltersForm;

    public function filtersForm(Form $form): Form
    {
        $currentYear = (int) now()->format('Y');

        $invoiceYears = Invoice::query()
            ->pluck('billing_month')
            ->map(fn (?string $m): ?string => $m && strlen($m) >= 4 ? substr($m, 0, 4) : null);

        $expenseYears = Expense::query()
            ->pluck('billing_month')
            ->map(fn (?string $m): ?string => $m && strlen($m) >= 4 ? substr($m, 0, 4) : null);

        $years = $invoiceYears
            ->merge($expenseYears)
            ->push((string) $currentYear)
            ->filter(fn (?string $y): bool => $y !== null && ctype_digit($y))
            ->unique()
            ->sortDesc()
            ->mapWithKeys(fn (string $y): array => [$y => $y])
            ->toArray();

        $months = [
            '01' => 'Januari',
            '02' => 'Februari',
            '03' => 'Maret',
            '04' => 'April',
            '05' => 'Mei',
            '06' => 'Juni',
            '07' => 'Juli',
            '08' => 'Agustus',
            '09' => 'September',
            '10' => 'Oktober',
            '11' => 'November',
            '12' => 'Desember',
        ];

        return $form
            ->schema([
                Section::make()
                    ->columns(['default' => 2, 'sm' => 2, 'md' => 4])
                    ->compact()
                    ->schema([
                        Select::make('month')
                            ->label('Bulan')
                            ->options($months)
                            ->default(now()->format('m'))
                            ->selectablePlaceholder(false),
                        Select::make('year')
                            ->label('Tahun')
                            ->options($years)
                            ->default((string) $currentYear)
                            ->selectablePlaceholder(false),
                    ]),
            ]);
    }
}
