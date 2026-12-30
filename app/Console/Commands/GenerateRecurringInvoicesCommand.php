<?php

namespace App\Console\Commands;

use App\Filament\Resources\InvoiceResource;
use App\Mail\RecurringInvoiceDraftReminder;
use App\Models\Invoice;
use App\Models\RecurringSchedule;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class GenerateRecurringInvoicesCommand extends Command
{
    protected $signature = 'invoices:generate-recurring {--force : Generate even if today is not the schedule billing_day}';

    protected $description = 'Generate draft invoices from active recurring schedules and send an internal email reminder.';

    public function handle(): int
    {
        $today = now();
        $billingMonth = $today->format('Y-m');
        $force = (bool) $this->option('force');

        $schedules = RecurringSchedule::query()
            ->where('is_active', true)
            ->with(['client', 'senderProfile'])
            ->when(! $force, fn ($query) => $query->where('billing_day', $today->day))
            ->get();

        if ($schedules->isEmpty()) {
            $this->info('Tidak ada jadwal recurring yang jatuh tempo hari ini.');

            return self::SUCCESS;
        }

        $generated = 0;

        foreach ($schedules as $schedule) {
            $alreadyExists = Invoice::query()
                ->where('client_id', $schedule->client_id)
                ->where('billing_month', $billingMonth)
                ->where('is_recurring', true)
                ->exists();

            if ($alreadyExists && ! $force) {
                continue;
            }

            $invoice = DB::transaction(function () use ($schedule, $billingMonth, $today): Invoice {
                $schedule->completed_cycles = (int) $schedule->completed_cycles + 1;
                if ($schedule->duration_type === 'fixed' && $schedule->total_cycles && $schedule->completed_cycles >= $schedule->total_cycles) {
                    $schedule->is_active = false;
                }
                $schedule->save();

                $items = collect($schedule->default_items ?? []);
                $subtotal = (float) $items->sum(
                    fn (array $item): float => ((float) ($item['qty'] ?? 1)) * ((float) ($item['unit_price'] ?? 0))
                );

                $invoiceNumber = InvoiceResource::generateInvoiceNumber($today);

                $invoice = Invoice::create([
                    'invoice_number' => $invoiceNumber,
                    'sender_profile_id' => $schedule->sender_profile_id,
                    'client_id' => $schedule->client_id,
                    'recurring_schedule_id' => $schedule->id,
                    'template_type' => $schedule->template_type ?: 'retainer_addon',
                    'billing_month' => $billingMonth,
                    'issue_date' => $today->toDateString(),
                    'due_date' => $today->copy()->addDays(7)->toDateString(),
                    'currency' => $schedule->currency ?: ($schedule->client?->default_currency ?: 'IDR'),
                    'subtotal' => $subtotal,
                    'dp_paid' => 0,
                    'total_amount' => $subtotal,
                    'status' => 'draft',
                    'is_recurring' => true,
                    'notes' => $schedule->notes ?: 'Silakan tambahkan add-on jika ada biaya tambahan bulan ini.',
                ]);

                foreach ($items as $item) {
                    $qty = (float) ($item['qty'] ?? 1);
                    $unitPrice = (float) ($item['unit_price'] ?? 0);
                    $invoice->items()->create([
                        'category' => $item['category'] ?? 'retainer',
                        'title' => $item['title'] ?? 'Layanan Rutin',
                        'description' => $item['description'] ?? null,
                        'period' => $item['period'] ?? $today->format('M Y'),
                        'qty' => $qty,
                        'unit_price' => $unitPrice,
                        'amount' => $qty * $unitPrice,
                    ]);
                }

                return $invoice;
            });

            $recipient = $schedule->senderProfile?->email ?: config('services.gmail.default_from', 'wibhinatih@gmail.com');

            try {
                Mail::to($recipient)->send(new RecurringInvoiceDraftReminder($invoice));
            } catch (\Throwable $e) {
                Log::warning('Gagal mengirim email pengingat draft invoice recurring: ' . $e->getMessage(), [
                    'invoice_id' => $invoice->id,
                    'recipient' => $recipient,
                ]);
            }

            $this->info("Draft dibuat: {$invoice->invoice_number} (pengingat -> {$recipient})");
            $generated++;
        }

        $this->info("Selesai: {$generated} draft invoice dibuat.");

        return self::SUCCESS;
    }
}
