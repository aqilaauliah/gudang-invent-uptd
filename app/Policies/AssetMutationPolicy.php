<?php

namespace App\Policies;

use App\Models\AssetMutation;
use App\Models\User;

class AssetMutationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('manage-asset-mutations');
    }

    public function view(User $user, AssetMutation $mutation): bool
    {
        return $user->can('manage-asset-mutations');
    }

    public function create(User $user): bool
    {
        return $user->can('manage-asset-mutations');
    }

    public function update(User $user, AssetMutation $mutation): bool
    {
        return $user->hasRole('Admin') && $user->can('manage-asset-mutations');
    }

    public function delete(User $user, AssetMutation $mutation): bool
    {
        return $user->hasRole('Admin') && $user->can('manage-asset-mutations');
    }
}
