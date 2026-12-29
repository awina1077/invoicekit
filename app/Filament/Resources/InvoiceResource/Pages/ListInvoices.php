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
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ListInvoices extends ListRecords
{
    protected static string $resource = InvoiceResource::class;

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('Semua')
                ->badge(fn (): int => Invoice::query()->count()),
            'draft' => Tab::make('Draft')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'draft'))
                ->badge(fn (): int => Invoice::query()->where('status', 'draft')->count())
                ->badgeColor('gray'),
            'sent' => Tab::make('Terkirim')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'sent'))
                ->badge(fn (): int => Invoice::query()->where('status', 'sent')->count())
                ->badgeColor('info'),
            'paid' => Tab::make('Lunas')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'paid'))
                ->badge(fn (): int => Invoice::query()->where('status', 'paid')->count())
                ->badgeColor('success'),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('import_csv')
                ->label('Import CSV')
                ->icon('heroicon-o-arrow-up-tray')
                ->color('info')
                ->modalHeading('Import Invoice dari CSV')
                ->modalDescription('Mendukung CSV flat multi-baris (1 baris = 1 item, dikelompokkan berdasarkan invoice_number). Kolom: invoice_number, client_name, template_type, billing_month, issue_date, due_date, currency, status, is_recurring, dp_paid, term_label, term_percentage, parent_invoice_number, notes, item_category, item_title, item_description, item_qty, item_unit_price. Kompatibel mundur jika kolom item dikosongkan.')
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

            $grouped = [];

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
                if ($invoiceNumber === '') {
                    continue;
                }

                if (! isset($grouped[$invoiceNumber])) {
                    $grouped[$invoiceNumber] = [
                        'meta' => $row,
                        'items' => [],
                    ];
                } else {
                    foreach ($row as $k => $v) {
                        if (($grouped[$invoiceNumber]['meta'][$k] ?? '') === '' && $v !== '') {
                            $grouped[$invoiceNumber]['meta'][$k] = $v;
                        }
                    }
                }

                $itemTitle = $row['item_title'] ?? '';
                if ($itemTitle !== '') {
                    $grouped[$invoiceNumber]['items'][] = [
                        'category' => $this->normalizeItemCategory($row['item_category'] ?? ''),
                        'title' => $itemTitle,
                        'description' => ($row['item_description'] ?? '') !== '' ? $row['item_description'] : null,
                        'period' => ($row['item_period'] ?? '') !== '' ? $row['item_period'] : null,
                        'qty' => ($row['item_qty'] ?? '') !== '' ? max(0, InvoiceResource::parseMoney($row['item_qty'])) : 1.0,
                        'unit_price' => InvoiceResource::parseMoney($row['item_unit_price'] ?? '0'),
                    ];
                }
            }

            if ($grouped === []) {
                return 0;
            }

            $count = 0;

            DB::transaction(function () use ($grouped, $senderProfileId, &$count): void {
                $pendingParents = [];

                foreach ($grouped as $invoiceNumber => $bundle) {
                    $row = $bundle['meta'];
                    $items = $bundle['items'];

                    $clientName = $row['client_name'] ?? '';
                    if ($clientName === '') {
                        continue;
                    }

                    $client = Client::firstOrCreate(['name' => $clientName]);

                    $templateType = $this->normalizeTemplateType($row['template_type'] ?? '');
                    $status = $this->normalizeStatus($row['status'] ?? '');
                    $currency = strtoupper($row['currency'] ?? '') ?: ($client->default_currency ?: 'IDR');
                    $isRecurring = in_array(
                        strtolower($row['is_recurring'] ?? ''),
                        ['1', 'true', 'yes', 'ya', 'recurring'],
                        true
                    );

                    $issueDate = $this->parseDate($row['issue_date'] ?? '') ?? now()->toDateString();
                    $dueDate = $this->parseDate($row['due_date'] ?? '');

                    $dpPaid = InvoiceResource::parseMoney($row['dp_paid'] ?? '0');
                    $termLabel = ($row['term_label'] ?? '') !== '' ? $row['term_label'] : null;
                    $termPercentage = ($row['term_percentage'] ?? '') !== ''
                        ? InvoiceResource::parseMoney($row['term_percentage'])
                        : null;

                    if ($items !== []) {
                        $subtotal = 0.0;
                        foreach ($items as $idx => $item) {
                            $amount = round($item['qty'] * $item['unit_price'], 2);
                            $items[$idx]['amount'] = $amount;
                            $subtotal += $amount;
                        }
                    } else {
                        $subtotal = InvoiceResource::parseMoney($row['subtotal'] ?? '0');
                    }

                    $netBase = max(0, $subtotal - $dpPaid);

                    if ($templateType === 'termin_dp') {
                        $pct = ($termPercentage !== null && $termPercentage > 0 && $termPercentage <= 100)
                            ? $termPercentage
                            : 100.0;
                        $totalAmount = min($netBase, round($subtotal * ($pct / 100), 2));
                    } elseif ($items === [] && ($row['total_amount'] ?? '') !== '') {
                        $totalAmount = InvoiceResource::parseMoney($row['total_amount']);
                    } else {
                        $totalAmount = $netBase;
                    }

                    $invoice = Invoice::updateOrCreate(
                        ['invoice_number' => $invoiceNumber],
                        [
                            'sender_profile_id' => $senderProfileId,
                            'client_id' => $client->id,
                            'template_type' => $templateType,
                            'term_label' => $termLabel,
                            'term_percentage' => $termPercentage,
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

                    if ($items !== []) {
                        $invoice->items()->delete();
                        foreach ($items as $item) {
                            $invoice->items()->create($item);
                        }
                    }

                    $parentNumber = $row['parent_invoice_number'] ?? '';
                    if ($parentNumber !== '') {
                        $pendingParents[$invoice->id] = $parentNumber;
                    }

                    $count++;
                }

                // Second pass: resolve parent_invoice_number -> parent_invoice_id
                foreach ($pendingParents as $invoiceId => $parentNumber) {
                    $parentId = Invoice::query()
                        ->where('invoice_number', $parentNumber)
                        ->value('id');

                    if ($parentId && $parentId !== $invoiceId) {
                        Invoice::query()
                            ->whereKey($invoiceId)
                            ->update(['parent_invoice_id' => $parentId]);
                    }
                }
            });

            return $count;
        } finally {
            fclose($handle);
        }
    }

    protected function normalizeTemplateType(string $value): string
    {
        $clean = strtolower(trim($value));

        return match ($clean) {
            'retainer_addon', 'retainer', 'retainer + add-on' => 'retainer_addon',
            'task_based', 'task', 'task-based' => 'task_based',
            'termin_dp', 'termin', 'termin dp/pelunasan', 'dp' => 'termin_dp',
            default => 'retainer_addon',
        };
    }

    protected function normalizeItemCategory(string $value): string
    {
        $clean = strtolower(trim($value));

        return match ($clean) {
            'retainer' => 'retainer',
            'addon', 'add_on', 'add-on' => 'addon',
            default => 'main',
        };
    }

    protected function normalizeStatus(string $value): string
    {
        $clean = strtolower(trim($value));

        return in_array($clean, ['draft', 'sent', 'paid', 'overdue', 'cancelled'], true)
            ? $clean
            : 'draft';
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
