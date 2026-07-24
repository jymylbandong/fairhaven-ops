<?php

namespace App\Policies;

use App\Models\Job;
use App\Models\User;

/**
 * Single-role internal tool — every logged-in office user has full access to every
 * record. No permission tiers exist in the brief, so this exists only to satisfy
 * Filament's default "deny unless a policy explicitly allows it" behaviour, not to
 * express any real access restriction.
 */
class JobPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Job $job): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Job $job): bool
    {
        return true;
    }

    public function delete(User $user, Job $job): bool
    {
        return true;
    }
}
