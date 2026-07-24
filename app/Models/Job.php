<?php

namespace App\Models;

use App\Enums\JobStatus;
use App\Enums\JobType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;

class Job extends Model
{
    protected $fillable = [
        'job_no',
        'site_id',
        'lead_technician_id',
        'job_type',
        'description',
        'status',
        'date_booked',
        'date_completed',
        'amount_ex_gst',
        'import_notes',
    ];

    protected function casts(): array
    {
        return [
            'status' => JobStatus::class,
            'job_type' => JobType::class,
            'date_booked' => 'date',
            'date_completed' => 'date',
            'amount_ex_gst' => 'decimal:2',
        ];
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function client(): HasOneThrough
    {
        return $this->hasOneThrough(Client::class, Site::class, 'id', 'id', 'site_id', 'client_id');
    }

    public function leadTechnician(): BelongsTo
    {
        return $this->belongsTo(Technician::class, 'lead_technician_id');
    }

    public function timesheets(): HasMany
    {
        return $this->hasMany(Timesheet::class);
    }

    /**
     * Everyone who logged hours on this job — the real staffing record, distinct from
     * the single `lead_technician_id`. See docs/findings.md #1.
     */
    public function technicians(): BelongsToMany
    {
        return $this->belongsToMany(Technician::class, 'timesheets')->distinct();
    }

    public function totalHours(): float
    {
        return (float) $this->timesheets()->sum('hours');
    }

    /**
     * "How many hours each person put in" (brief, Task 2) — hours per technician on this
     * job, not just the flat timesheet list.
     *
     * @return \Illuminate\Support\Collection<int, array{technician: Technician, hours: float}>
     */
    public function hoursByTechnician(): \Illuminate\Support\Collection
    {
        return $this->timesheets()
            ->selectRaw('technician_id, SUM(hours) as total_hours')
            ->groupBy('technician_id')
            ->with('technician')
            ->get()
            ->map(fn (Timesheet $row) => [
                'technician' => $row->technician,
                'hours' => (float) $row->total_hours,
            ]);
    }

    /**
     * Labour cost = hours logged x each technician's cost rate.
     * Null if any contributing technician has no cost rate on file (e.g. J. Fitzsimmons,
     * see docs/findings.md #8) — showing a partial figure would understate true cost.
     */
    public function labourCost(): ?float
    {
        $timesheets = $this->timesheets()->with('technician')->get();

        if ($timesheets->isEmpty()) {
            return null;
        }

        if ($timesheets->contains(fn (Timesheet $t) => $t->technician === null || $t->technician->cost_rate === null)) {
            return null;
        }

        return (float) $timesheets->sum(fn (Timesheet $t) => $t->hours * (float) $t->technician->cost_rate);
    }

    public function isOutstanding(): bool
    {
        return $this->status->isOutstanding();
    }
}
