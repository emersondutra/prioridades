<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PriorityStatus extends Model
{
    protected $fillable = ['team_id', 'name', 'slug', 'is_closed', 'sort_order'];

    protected function casts(): array
    {
        return ['is_closed' => 'boolean'];
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function priorities(): HasMany
    {
        return $this->hasMany(ProcessPriority::class, 'status_id');
    }
}

