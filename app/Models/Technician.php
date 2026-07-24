<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Technician extends Model
{
    protected $fillable = [
        'name',
        'role',
        'charge_rate',
        'cost_rate',
        'start_date',
        'licence_no',
        'active',
    ];

    protected function casts(): array
    {
        return [
            'charge_rate' => 'decimal:2',
            'cost_rate' => 'decimal:2',
            'start_date' => 'date',
            'active' => 'boolean',
        ];
    }

    public function timesheets(): HasMany
    {
        return $this->hasMany(Timesheet::class);
    }

    /**
     * Jobs where this technician logged hours (not necessarily jobs they lead).
     */
    public function jobs(): BelongsToMany
    {
        return $this->belongsToMany(Job::class, 'timesheets')->distinct();
    }

    /**
     * Jobs where this technician is the named lead — not derivable from timesheets,
     * see docs/findings.md #1.
     */
    public function leadJobs(): HasMany
    {
        return $this->hasMany(Job::class, 'lead_technician_id');
    }

    public function totalHours(): float
    {
        return (float) $this->timesheets()->sum('hours');
    }
}
