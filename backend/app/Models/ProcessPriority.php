<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class ProcessPriority extends Model
{
    protected $table = 'priority_processes';

    protected $fillable = [
        'team_id',
        'process_number',
        'subject',
        'description',
        'responsible',
        'responsible_management',
        'responsible_collaborator',
        'impediments',
        'status_id',
        'justification',
        'due_date',
        'notes',
        'reporting_directorate_id',
        'created_by_id',
    ];

    protected function casts(): array
    {
        return ['due_date' => 'date'];
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(PriorityStatus::class, 'status_id');
    }

    public function directorate(): BelongsTo
    {
        return $this->belongsTo(ReportingDirectorate::class, 'reporting_directorate_id');
    }

    public function concessionaires(): BelongsToMany
    {
        return $this->belongsToMany(
            Concessionaire::class,
            'priority_process_concessionaire',
            'priority_process_id',
            'concessionaire_id',
        );
    }

    public function meetings(): BelongsToMany
    {
        return $this->belongsToMany(
            Meeting::class,
            'meeting_priority_process',
            'priority_process_id',
            'meeting_id',
        );
    }
}

