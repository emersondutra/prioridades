<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AlertNotification extends Model
{
    protected $fillable = [
        'team_id',
        'user_id',
        'priority_process_id',
        'alert_key',
        'message',
        'due_date',
        'read_at',
    ];

    protected function casts(): array
    {
        return ['due_date' => 'date', 'read_at' => 'datetime'];
    }

    public function priority(): BelongsTo
    {
        return $this->belongsTo(ProcessPriority::class, 'priority_process_id');
    }
}

