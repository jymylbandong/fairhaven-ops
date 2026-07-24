<?php

namespace App\Policies;

use App\Models\Site;
use App\Models\User;

/**
 * See JobPolicy — same single-role rationale applies to every model in this app.
 */
class SitePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Site $site): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Site $site): bool
    {
        return true;
    }

    public function delete(User $user, Site $site): bool
    {
        return true;
    }
}
