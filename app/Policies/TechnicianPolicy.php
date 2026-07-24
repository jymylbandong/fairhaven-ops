<?php

namespace App\Policies;

use App\Models\Technician;
use App\Models\User;

/**
 * See JobPolicy — same single-role rationale applies to every model in this app.
 */
class TechnicianPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Technician $technician): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Technician $technician): bool
    {
        return true;
    }

    public function delete(User $user, Technician $technician): bool
    {
        return true;
    }
}
