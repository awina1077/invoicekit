<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\InvoiceResource;
use App\Mail\RecurringInvoiceDraftReminder;
use App\Models\Invoice;
use App\Models\RecurringSchedule;
use Filament\Notifications\Notification;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class UpcomingRemindersWidget extends BaseWidget
{
    protected static ?int $sort = 4;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'Pengingat Tagihan Terdekat';

    public function table(Table $table): Table
    {
        return $table
            ->query(
                RecurringSchedule::query()
                    ->where('is_active', true)
                    ->with(['client', 'senderProfile'])
                    ->orderBy('billing_day')
            )
            ->paginated(false)
            ->columns([
                Tables\Columns\TextColumn::make('client.name')
                    ->label('Klien')
                    ->weight('bold'),
                Tables\Columns\TextColumn::make('billing_day')
                    ->label('Tanggal Tagih')
                    ->formatStateUsing(fn (int $state): string => "Tgl {$state}"),
                Tables\Columns\TextColumn::make('duration_type')
                    ->label('Siklus')
                    ->badge()
                    ->state(function (RecurringSchedule $record): string {
                        $completed = $record->getCompletedCyclesCount();

                        if ($record->duration_type === 'fixed') {
                            $target = (int) ($record->total_cycles ?? 0);
                            if ($target > 0 && $completed >= $target) {
                                return "{$completed} / {$target} — Selesai";
                            }
                            $suffix = ($target > 0 && ($completed + 1) >= $target) ? ' — Siklus Terakhir!' : '';

                            return "{$completed} / {$target}{$suffix}";
                        }

                        return "{$completed} / ∞";
                    })
                    ->color(function (RecurringSchedule $record): string {
                        $completed = $record->getCompletedCyclesCount();
                        $target = (int) ($record->total_cycles ?? 0);

                        if ($record->duration_type === 'fixed' && $target > 0 && $completed >= $target) {
                            return 'success';
                        }

                        if ($record->duration_type === 'fixed' && $target > 0 && ($completed + 1) >= $target) {
                            return 'warning';
                        }

                        return 'gray';
                    }),
                Tables\Columns\TextColumn::make('base_amount')
                    ->label('Base Amount')
                    ->state(function (RecurringSchedule $record): string {
                        $total = collect($record->default_items ?? [])
                            ->sum(fn (array $item): float => ((float) ($item['qty'] ?? 1)) * ((float) ($item['unit_price'] ?? 0)));

                        return 'Rp ' . number_format($total, 0, ',', '.');
                    }),
            ])
            ->actions([
                Tables\Actions\Action::make('generate_draft')
                    ->label('Generate Draft')
                    ->icon('heroicon-o-document-plus')
                    ->color('primary')
                    ->button()
                    ->size('xs')
                    ->disabled(fn (RecurringSchedule $record): bool => $record->isCompleted())
                    ->action(function (RecurringSchedule $record) {
                        if ($record->isCompleted()) {
                            $record->syncCycleStatus();

                            Notification::make()
                                ->title('Jadwal sudah mencapai target total siklus.')
                                ->warning()
                                ->send();

                            return null;
                        }

                        $invoice = DB::transaction(function () use ($record): Invoice {
                            $items = collect($record->default_items ?? []);
                            $subtotal = (float) $items->sum(
                                fn (array $item): float => ((float) ($item['qty'] ?? 1)) * ((float) ($item['unit_price'] ?? 0))
                            );

                            $invoiceNumber = InvoiceResource::generateInvoiceNumber(now());

                            $invoice = Invoice::create([
                                'invoice_number' => $invoiceNumber,
                                'sender_profile_id' => $record->sender_profile_id,
                                'client_id' => $record->client_id,
                                'recurring_schedule_id' => $record->id,
                                'template_type' => $record->template_type ?: 'retainer_addon',
                                'billing_month' => now()->format('Y-m'),
                                'issue_date' => now()->toDateString(),
                                'due_date' => now()->addDays(7)->toDateString(),
                                'currency' => $record->currency ?: ($record->client?->default_currency ?: 'IDR'),
                                'subtotal' => $subtotal,
                                'dp_paid' => 0,
                                'total_amount' => $subtotal,
                                'status' => 'draft',
                                'is_recurring' => true,
                                'notes' => $record->notes ?: 'Silakan tambahkan add-on jika ada biaya tambahan bulan ini.',
                            ]);

                            foreach ($items as $item) {
                                $qty = (float) ($item['qty'] ?? 1);
                                $unitPrice = (float) ($item['unit_price'] ?? 0);
                                $invoice->items()->create([
                                    'category' => $item['category'] ?? 'retainer',
                                    'title' => $item['title'] ?? 'Layanan Rutin',
                                    'description' => $item['description'] ?? null,
                                    'period' => $item['period'] ?? now()->format('M Y'),
                                    'qty' => $qty,
                                    'unit_price' => $unitPrice,
                                    'amount' => $qty * $unitPrice,
                                ]);
                            }

                            return $invoice;
                        });

                        $recipient = $record->senderProfile?->email ?: config('services.gmail.default_from', 'wibhinatih@gmail.com');

                        try {
                            Mail::to($recipient)->send(new RecurringInvoiceDraftReminder($invoice));
                        } catch (\Throwable $e) {
                            Log::warning('Gagal mengirim email pengingat draft invoice recurring: ' . $e->getMessage(), [
                                'invoice_id' => $invoice->id,
                                'recipient' => $recipient,
                            ]);
                        }

                        Notification::make()
                            ->title("Draft {$invoice->invoice_number} berhasil dibuat")
                            ->success()
                            ->send();

                        return redirect(InvoiceResource::getUrl('edit', ['record' => $invoice]));
                    }),
            ])
            ->emptyStateHeading('Tidak ada jadwal recurring aktif.');
    }
}
