<?php

namespace App\Console\Commands;

use App\Models\Invoice;
use Illuminate\Console\Command;

class CleanupOldRecurringFlagsCommand extends Command
{
    protected $signature = 'invoices:cleanup-recurring {--before=2026-11 : Reset is_recurring=false for invoices with billing_month earlier than this (YYYY-MM)}';

    protected $description = 'Turn off is_recurring flag on old archive invoices without touching totals or items.';

    public function handle(): int
    {
        $before = (string) $this->option('before');

        $updated = Invoice::query()
            ->where('is_recurring', true)
            ->where('billing_month', '<', $before)
            ->update(['is_recurring' => false]);

        $this->info("Selesai: {$updated} invoice lama (sebelum {$before}) diset is_recurring = false.");

        return self::SUCCESS;
    }
}
