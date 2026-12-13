<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Meeting extends Model
{
    protected $fillable = ['team_id', 'type', 'meeting_at', 'title', 'agenda', 'status', 'notes'];

    protected function casts(): array
    {
        return ['meeting_at' => 'datetime'];
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function priorities(): BelongsToMany
    {
        return $this->belongsToMany(
            ProcessPriority::class,
            'meeting_priority_process',
            'meeting_id',
            'priority_process_id',
        );
    }
}

