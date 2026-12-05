<?php

namespace App\Services\Pulse;

use App\Models\Source;
use App\Models\User;
use Illuminate\Support\Collection;

class SourceLoader
{
    /**
     * Load only necessary source metadata for the user to optimize memory usage.
     *
     * @return Collection<Source>
     */
    public function load(User $user, Collection $sourceIds): Collection
    {
        if ($sourceIds->isEmpty()) {
            return collect();
        }

        return Source::query()
            ->whereIn('id', $sourceIds)
            ->select(['id', 'source_name', 'slug', 'source_icon', 'created_at'])
            ->with([
                'userSettings' => function ($q) use ($user) {
                    $q->where('user_id', $user->id)
                        ->select(['source_id', 'user_id', 'status', 'is_favorite', 'custom_name', 'watchlist_type']);
                },
            ])
            ->get();
    }
}
