<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RecurringSchedule extends Model
{
    use HasFactory;

    protected $fillable = [
        'source_invoice_id',
        'sender_profile_id',
        'client_id',
        'project_id',
        'template_type',
        'currency',
        'billing_day',
        'duration_type',
        'total_cycles',
        'completed_cycles',
        'default_items',
        'notes',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'billing_day' => 'integer',
            'total_cycles' => 'integer',
            'completed_cycles' => 'integer',
            'default_items' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function sourceInvoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'source_invoice_id');
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class, 'recurring_schedule_id');
    }

    public function generatedInvoices(): HasMany
    {
        return $this->invoices();
    }

    public function getCompletedCyclesCount(): int
    {
        return (int) $this->invoices()->count();
    }

    public function isCompleted(): bool
    {
        return $this->duration_type === 'fixed'
            && $this->total_cycles !== null
            && $this->total_cycles > 0
            && $this->getCompletedCyclesCount() >= $this->total_cycles;
    }

    public function isDueOn(Carbon $date): bool
    {
        $effectiveDay = min((int) $this->billing_day, $date->daysInMonth);

        return $date->day === $effectiveDay;
    }

    public function syncCycleStatus(): void
    {
        $actualCount = $this->getCompletedCyclesCount();
        $this->completed_cycles = $actualCount;

        if ($this->duration_type === 'fixed' && $this->total_cycles !== null && $this->total_cycles > 0) {
            $this->is_active = $actualCount < $this->total_cycles;
        }

        $this->saveQuietly();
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
}
