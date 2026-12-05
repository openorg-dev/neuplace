<?php

namespace App\Policies;

use App\Models\Integration;
use App\Models\User;

class IntegrationPolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return false;
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Integration $integration): bool
    {
        return $user->id === $integration->user_id;
    }

    public function update(User $user, Integration $integration): bool
    {
        return $user->id === $integration->user_id;
    }

    public function delete(User $user, Integration $integration): bool
    {
        return $user->id === $integration->user_id;
    }

    public function restore(User $user, Integration $integration): bool
    {
        return $user->id === $integration->user_id;
    }

    public function forceDelete(User $user, Integration $integration): bool
    {
        return $user->id === $integration->user_id;
    }
}
