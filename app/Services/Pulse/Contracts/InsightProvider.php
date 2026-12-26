<?php

namespace App\Services\Pulse\Contracts;

use App\Models\User;
use App\Services\Pulse\DTO\Insight;
use App\Services\Pulse\DTO\PulseDataset;
use Illuminate\Support\Collection;

interface InsightProvider
{
    /**
     * Evaluate the user's state and return an Insight if conditions are met.
     */
    public function evaluate(User $user, PulseDataset $dataset): Insight|array|Collection|null;
}
