<?php

namespace App\Filament\Resources\InvoiceResource\Pages;

use App\Filament\Resources\InvoiceResource;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\SenderProfile;
use Carbon\Carbon;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ListInvoices extends ListRecords
{
    protected static string $resource = InvoiceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('import_csv')
                ->label('Import CSV')
                ->icon('heroicon-o-arrow-up-tray')
                ->color('info')
                ->modalHeading('Import Invoice dari CSV')
                ->modalDescription('Unggah file .csv dengan kolom: invoice_number, client_name, billing_month, issue_date, due_date, currency, subtotal, dp_paid, total_amount, status, is_recurring, notes.')
                ->form([
                    Forms\Components\FileUpload::make('file')
                        ->label('File CSV')
                        ->disk('local')
                        ->directory('imports')
                        ->acceptedFileTypes(['text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel'])
                        ->required(),
                ])
                ->action(function (array $data): void {
                    $senderProfileId = SenderProfile::query()->value('id');
                    if (! $senderProfileId) {
                        Notification::make()
                            ->title('Profil Pengirim belum ada')
                            ->body('Buat minimal satu Profil Pengirim terlebih dahulu sebelum melakukan import CSV.')
                            ->danger()
                            ->send();

                        return;
                    }

                    $relativePath = $data['file'];
                    $fullPath = Storage::disk('local')->path($relativePath);

                    if (! is_file($fullPath)) {
                        Notification::make()
                            ->title('File tidak ditemukan')
                            ->danger()
                            ->send();

                        return;
                    }

                    $importedCount = 0;

                    try {
                        $importedCount = $this->importCsvFile($fullPath, $senderProfileId);
                    } finally {
                        Storage::disk('local')->delete($relativePath);
                    }

                    Notification::make()
                        ->title('Import CSV selesai')
                        ->body("{$importedCount} invoice berhasil diimpor / diperbarui.")
                        ->success()
                        ->send();
                }),
            Actions\CreateAction::make(),
        ];
    }

    protected function importCsvFile(string $fullPath, int $senderProfileId): int
    {
        $handle = fopen($fullPath, 'r');
        if ($handle === false) {
            return 0;
        }

        try {
            $rawHeaders = fgetcsv($handle);
            if (! is_array($rawHeaders) || $rawHeaders === []) {
                return 0;
            }

            $headers = array_map(function (?string $header, int $index): string {
                $clean = trim((string) $header);
                if ($index === 0) {
                    $clean = preg_replace('/^\xEF\xBB\xBF/', '', $clean) ?? $clean;
                }

                return strtolower($clean);
            }, $rawHeaders, array_keys($rawHeaders));

            $count = 0;

            DB::transaction(function () use ($handle, $headers, $senderProfileId, &$count): void {
                while (($values = fgetcsv($handle)) !== false) {
                    if ($values === [null] || $values === []) {
                        continue;
                    }

                    $row = [];
                    foreach ($headers as $idx => $key) {
                        if ($key !== '') {
                            $row[$key] = isset($values[$idx]) ? trim((string) $values[$idx]) : '';
                        }
                    }

                    $invoiceNumber = $row['invoice_number'] ?? '';
                    $clientName = $row['client_name'] ?? '';
                    if ($invoiceNumber === '' || $clientName === '') {
                        continue;
                    }

                    $client = Client::firstOrCreate(['name' => $clientName]);

                    $subtotal = $this->parseNumber($row['subtotal'] ?? '0');
                    $dpPaid = $this->parseNumber($row['dp_paid'] ?? '0');
                    $totalAmount = ($row['total_amount'] ?? '') !== ''
                        ? $this->parseNumber($row['total_amount'])
                        : max(0, $subtotal - $dpPaid);

                    $issueDate = $this->parseDate($row['issue_date'] ?? '') ?? now()->toDateString();
                    $dueDate = $this->parseDate($row['due_date'] ?? '');

                    $currency = strtoupper($row['currency'] ?? '') ?: ($client->default_currency ?: 'IDR');
                    $status = strtolower($row['status'] ?? '') ?: 'draft';
                    $isRecurring = in_array(
                        strtolower($row['is_recurring'] ?? ''),
                        ['1', 'true', 'yes', 'ya', 'recurring'],
                        true
                    );

                    Invoice::updateOrCreate(
                        ['invoice_number' => $invoiceNumber],
                        [
                            'sender_profile_id' => $senderProfileId,
                            'client_id' => $client->id,
                            'billing_month' => ($row['billing_month'] ?? '') !== '' ? $row['billing_month'] : now()->format('Y-m'),
                            'issue_date' => $issueDate,
                            'due_date' => $dueDate,
                            'currency' => $currency,
                            'subtotal' => $subtotal,
                            'dp_paid' => $dpPaid,
                            'total_amount' => $totalAmount,
                            'status' => $status,
                            'is_recurring' => $isRecurring,
                            'notes' => ($row['notes'] ?? '') !== '' ? $row['notes'] : null,
                        ]
                    );

                    $count++;
                }
            });

            return $count;
        } finally {
            fclose($handle);
        }
    }

    protected function parseNumber(string $value): float
    {
        $normalized = str_replace(['Rp', '$', ' ', ','], '', $value);

        return is_numeric($normalized) ? (float) $normalized : 0.0;
    }

    protected function parseDate(string $value): ?string
    {
        if ($value === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }
}
