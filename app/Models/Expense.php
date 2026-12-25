<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Expense extends Model
{
    use HasFactory;

    protected $fillable = [
        'category',
        'recipient_name',
        'project_id',
        'invoice_id',
        'billing_month',
        'base_salary',
        'additional_amount',
        'total_amount',
        'paid_at',
        'status',
        'notes',
        'proof_path',
        'is_recurring',
    ];

    protected function casts(): array
    {
        return [
            'base_salary' => 'decimal:2',
            'additional_amount' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'paid_at' => 'date',
            'is_recurring' => 'boolean',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
