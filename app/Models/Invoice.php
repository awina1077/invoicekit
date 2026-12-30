<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends Model
{
    use HasFactory;

    protected $fillable = [
        'invoice_number',
        'sender_profile_id',
        'client_id',
        'project_id',
        'parent_invoice_id',
        'recurring_schedule_id',
        'template_type',
        'term_label',
        'term_percentage',
        'billing_month',
        'issue_date',
        'due_date',
        'currency',
        'lang',
        'subtotal',
        'dp_paid',
        'total_amount',
        'status',
        'is_recurring',
        'privy_space',
        'notes',
        'pdf_path',
        'email_drafted_at',
    ];

    protected function casts(): array
    {
        return [
            'issue_date' => 'date',
            'due_date' => 'date',
            'subtotal' => 'decimal:2',
            'dp_paid' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'term_percentage' => 'decimal:2',
            'is_recurring' => 'boolean',
            'privy_space' => 'boolean',
            'email_drafted_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Invoice $invoice): void {
            if ($invoice->issue_date && (blank($invoice->billing_month) || $invoice->isDirty('issue_date'))) {
                $invoice->billing_month = Carbon::parse($invoice->issue_date)->format('Y-m');
            }
        });

        static::saved(function (Invoice $invoice): void {
            if ($invoice->wasRecentlyCreated || $invoice->wasChanged('recurring_schedule_id')) {
                if ($invoice->recurring_schedule_id) {
                    RecurringSchedule::query()->find($invoice->recurring_schedule_id)?->syncCycleStatus();
                }

                $originalScheduleId = $invoice->getOriginal('recurring_schedule_id');
                if ($originalScheduleId && $originalScheduleId !== $invoice->recurring_schedule_id) {
                    RecurringSchedule::query()->find($originalScheduleId)?->syncCycleStatus();
                }
            }
        });

        static::deleted(function (Invoice $invoice): void {
            if (! $invoice->recurring_schedule_id) {
                return;
            }

            RecurringSchedule::query()->find($invoice->recurring_schedule_id)?->syncCycleStatus();
        });
    }

    public function recurringSchedule(): BelongsTo
    {
        return $this->belongsTo(RecurringSchedule::class);
    }

    public function senderProfile(): BelongsTo
    {
        return $this->belongsTo(SenderProfile::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function parentInvoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'parent_invoice_id');
    }

    public function childInvoices(): HasMany
    {
        return $this->hasMany(Invoice::class, 'parent_invoice_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    /**
     * Sum total_amount across this invoice and all of its parent_invoice_id ancestors.
     */
    public function getAccumulatedPaidInChain(): float
    {
        $total = 0.0;
        $visited = [];
        $current = $this;

        while ($current && ! in_array($current->id, $visited, true)) {
            $visited[] = $current->id;
            $total += (float) $current->total_amount;

            $parentId = $current->parent_invoice_id;
            $current = $parentId ? static::query()->find($parentId) : null;
        }

        return $total;
    }

    /**
     * Remaining balance of the project after subtracting all paid terms in the chain up to this invoice.
     */
    public function getProjectRemainingBalance(): float
    {
        return max(0, (float) $this->subtotal - $this->getAccumulatedPaidInChain());
    }

    /**
     * Option label for parent_invoice_id select dropdown.
     */
    public function formatParentOptionLabel(): string
    {
        $clientName = trim((string) ($this->client?->name ?? 'Tanpa Klien'));
        $termLabel = trim((string) ($this->term_label ?: 'Termin'));
        $remaining = number_format($this->getProjectRemainingBalance(), 0, ',', '.');

        return "{$this->invoice_number} | {$clientName} | {$termLabel} — Sisa: Rp {$remaining}";
    }
}
