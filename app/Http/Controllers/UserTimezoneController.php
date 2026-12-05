<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Cache\SpotlightSnapshotCache;
use App\Cache\WatchlistCache;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class UserTimezoneController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $validated = $request->validate([
            'timezone' => ['required', 'string', 'timezone:all_with_bc'],
        ]);

        $user = $request->user();

        if ($user->timezone === $validated['timezone']) {
            return response()->noContent();
        }

        $user->update(['timezone' => $validated['timezone']]);

        SpotlightSnapshotCache::invalidate($user->id);
        WatchlistCache::invalidate($user->id);

        return response()->noContent();
    }
}
