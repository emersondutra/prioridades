<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Concessionaire extends Model
{
    protected $fillable = ['team_id', 'name', 'acronym', 'cnpj', 'active'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function priorities(): BelongsToMany
    {
        return $this->belongsToMany(
            ProcessPriority::class,
            'priority_process_concessionaire',
            'concessionaire_id',
            'priority_process_id',
        );
    }
}

