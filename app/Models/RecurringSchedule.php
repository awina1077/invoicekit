<?php

namespace App\Models;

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

    public function generatedInvoices(): HasMany
    {
        return $this->hasMany(Invoice::class, 'recurring_schedule_id');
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
