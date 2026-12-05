<?php

namespace App\Services;

use App\Models\Source;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Deletes sources with no remaining followers (including soft-deleted) and no remaining emails.
 *
 * Deleting a source cascades to subscriptions, emails, favorites, and feedback, so all
 * four relations must be absent before a source is considered orphaned.
 */
class OrphanSourceService
{
    /**
     * @param  array<int>|null  $sourceIds  null for all sources
     */
    public function query(?array $sourceIds = null): Builder
    {
        return Source::query()
            ->when($sourceIds !== null, fn (Builder $q) => $q->whereIn('id', $sourceIds))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))
                ->from('user_source_settings')
                ->whereColumn('user_source_settings.source_id', 'sources.id'))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))
                ->from('extracted_emails')
                ->whereColumn('extracted_emails.source_id', 'sources.id'))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))
                ->from('favorites')
                ->whereColumn('favorites.source_id', 'sources.id'))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))
                ->from('source_feedbacks')
                ->whereColumn('source_feedbacks.source_id', 'sources.id'));
    }

    /**
     * @param  array<int>|null  $sourceIds
     */
    public function prune(?array $sourceIds = null): int
    {
        $deleted = 0;

        $this->query($sourceIds)->chunkById(100, function ($sources) use (&$deleted) {
            foreach ($sources as $source) {
                $this->delete($source);
                $deleted++;
            }
        });

        if ($deleted > 0) {
            Log::info('[OrphanSourceService] Pruned orphaned sources', ['count' => $deleted]);
        }

        return $deleted;
    }

    /**
     * Delete the source, its Scout search index entry, and its stored icon copy.
     * Related rows are removed via foreign key cascades.
     */
    public function delete(Source $source): void
    {
        self::forgetStoredIcon($source->id);

        $source->delete();
    }

    public static function forgetStoredIcon(int $sourceId): void
    {
        Storage::disk('public')->delete("source-icons/{$sourceId}.jpg");
    }
}
