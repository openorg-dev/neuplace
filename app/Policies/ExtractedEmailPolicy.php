<?php

namespace App\Policies;

use App\Models\ExtractedEmail;
use App\Models\User;

class ExtractedEmailPolicy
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
    public function view(User $user, ExtractedEmail $extractedEmail): bool
    {
        return $user->id === $extractedEmail->user_id;
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return false;
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, ExtractedEmail $extractedEmail): bool
    {
        return false;
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, ExtractedEmail $extractedEmail): bool
    {
        return $user->id === $extractedEmail->user_id;
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, ExtractedEmail $extractedEmail): bool
    {
        return false;
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, ExtractedEmail $extractedEmail): bool
    {
        return $user->id === $extractedEmail->user_id;
    }
}
