<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RecurringSchedule extends Model
{
    use HasFactory;

    protected $fillable = [
        'sender_profile_id',
        'client_id',
        'project_id',
        'billing_day',
        'duration_type',
        'total_cycles',
        'completed_cycles',
        'default_items',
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
