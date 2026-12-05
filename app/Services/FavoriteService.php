<?php

namespace App\Services;

use App\Models\Favorite;
use App\Traits\LogsExceptions;
use Illuminate\Support\Facades\DB;

class FavoriteService
{
    use LogsExceptions;

    public function toggle(int $userId, int $sourceId): array
    {
        try {
            return DB::transaction(function () use ($userId, $sourceId) {

                $favorite = Favorite::where('user_id', $userId)
                    ->where('source_id', $sourceId)
                    ->first();

                if ($favorite) {
                    $favorite->delete();

                    return [
                        'success' => true,
                        'is_favorite' => false,
                        'message' => 'Removed from favorites',
                    ];
                }

                Favorite::create([
                    'user_id' => $userId,
                    'source_id' => $sourceId,
                ]);

                return [
                    'success' => true,
                    'is_favorite' => true,
                    'message' => 'Added to favorites',
                ];
            });
        } catch (\Throwable $e) {

            $this->logException($e, 'favorite.toggle', [
                'user_id' => $userId,
                'source_id' => $sourceId,
            ]);

            // Rethrow so the UI handles the error normally
            throw $e;
        }
    }
}
