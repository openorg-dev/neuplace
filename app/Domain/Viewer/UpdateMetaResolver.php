<?php

namespace App\Domain\Viewer;

use App\Domain\Updates\DTO\UpdateDTO;
use App\Models\ExtractedEmail;
use Illuminate\Support\Facades\Auth;

class UpdateMetaResolver
{
    public function resolve(string $publicId): array
    {
        $userId = Auth::id();

        $item = ExtractedEmail::withTrashed()
            ->where('user_id', $userId)
            ->where('public_id', $publicId)
            ->first();

        if (! $item) {
            return [];
        }

        return [
            'id' => $item->id,
            'publicId' => $item->public_id,
            'title' => $item->subject,
            'isSaved' => (bool) $item->saved_at,
            'sourceId' => $item->source_id,
            'formatted_date' => UpdateDTO::formatSentAt(
                $item->sent_at?->timezone(auth()->user()->timezone ?? 'UTC')
            ),
        ];
    }
}
