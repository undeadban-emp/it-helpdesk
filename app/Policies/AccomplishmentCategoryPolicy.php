<?php

namespace App\Policies;

use App\Models\AccomplishmentCategory;
use App\Models\User;

/** Admin → Categories (rows in the Accomplishment database). Admins only; never deleted. */
class AccomplishmentCategoryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, AccomplishmentCategory $category): bool
    {
        return $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, AccomplishmentCategory $category): bool
    {
        return $user->isAdmin();
    }

    /** Shared with the Accomplishment system, so categories are hidden (is_online = 0), not deleted. */
    public function delete(User $user, AccomplishmentCategory $category): bool
    {
        return false;
    }

    public function restore(User $user, AccomplishmentCategory $category): bool
    {
        return false;
    }
}
