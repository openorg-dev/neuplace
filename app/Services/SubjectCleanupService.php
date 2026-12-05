<?php

namespace App\Services;

use App\Helpers\SubjectCleaner;
use App\Models\ExtractedEmail;

class SubjectCleanupService
{
    /**
     * Apply SubjectCleaner to a user's existing updates (including trashed ones).
     *
     * Full models are loaded on purpose: save() rebuilds the Scout document from
     * toSearchableArray(), and a model loaded with only a few columns would blank
     * the rest of the search index entry.
     *
     * @return array{changed: int, samples: array<int, array{0: string, 1: string}>}
     */
    public function cleanExistingForUser(int $userId, bool $dryRun = false): array
    {
        $changed = 0;
        $samples = [];

        ExtractedEmail::withTrashed()
            ->where('user_id', $userId)
            ->whereNotNull('subject')
            ->chunkById(100, function ($emails) use ($dryRun, &$changed, &$samples) {
                foreach ($emails as $email) {
                    $cleaned = SubjectCleaner::clean($email->subject);

                    if ($cleaned === $email->subject) {
                        continue;
                    }

                    $changed++;
                    if (count($samples) < 5) {
                        $samples[] = [$email->subject, $cleaned];
                    }

                    if (! $dryRun) {
                        $email->subject = $cleaned;
                        $email->save();
                    }
                }
            });

        return ['changed' => $changed, 'samples' => $samples];
    }
}
