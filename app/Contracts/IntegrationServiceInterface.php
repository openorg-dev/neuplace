<?php

namespace App\Contracts;

use App\Models\User;

interface IntegrationServiceInterface
{
    public function initialize(User $user): bool;

    public function sync(): bool;
}
