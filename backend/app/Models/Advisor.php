<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Advisor extends Model
{
    protected $fillable = ['reporting_directorate_id', 'name'];

    public function directorate(): BelongsTo
    {
        return $this->belongsTo(ReportingDirectorate::class, 'reporting_directorate_id');
    }
}

