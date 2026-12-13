<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ReportingDirectorate extends Model
{
    protected $fillable = ['team_id', 'acronym', 'name'];

    public function advisors(): HasMany
    {
        return $this->hasMany(Advisor::class);
    }

    public function priorities(): HasMany
    {
        return $this->hasMany(ProcessPriority::class, 'reporting_directorate_id');
    }
}

