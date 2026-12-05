<?php

namespace App\Traits;

use App\Constants\UpdateAction;
use App\Domain\Updates\DTO\UpdateDTO;
use App\Events\Cache\UpdatesRead;
use App\Models\ExtractedEmail;
use App\Models\Update;
use Illuminate\Support\Facades\Gate;

trait HandlesUpdateNavigation
{
    protected function findUpdateOrFail(int $id): ExtractedEmail
    {
        $item = collect($this->updates)->firstWhere('id', $id);

        if ($item) {
            return ExtractedEmail::withTrashed()->where('user_id', auth()->id())->findOrFail($id);
        }

        return ExtractedEmail::withTrashed()->where('user_id', auth()->id())->findOrFail($id);
    }

    protected function authorizeUpdate(ExtractedEmail $update): void
    {
        if (! Gate::allows('view', $update)) {
            abort(403);
        }
    }

    protected function processUpdateRead(ExtractedEmail $update): void
    {
        $updates = [];

        if (! $update->read_at) {
            $updates['read_at'] = now();
            $updates['is_archived'] = true;
        }

        $isFirstEngagement = false;
        if (! $update->engaged_at) {
            $updates['engaged_at'] = now();
            $isFirstEngagement = true;
        }

        if (! empty($updates)) {
            $update->update($updates);

            if (isset($updates['read_at'])) {
                // 🧠 Update Spotlight cache state with both timestamps for full state persistence
                app(\App\Domain\Updates\SpotlightEngine::class)->updateItemInCache($update->user_id, $update->id, [
                    'read_at' => $update->read_at?->toIso8601String(),
                    'engaged_at' => $update->engaged_at?->toIso8601String(),
                ]);

                $this->dispatchItemsRead([$update->id], [
                    'source_id' => $update->source_id,
                ]);

                UpdatesRead::dispatch($update->user_id, 'single');
            }

            if ($isFirstEngagement) {
                $this->dispatch(
                    'business.update.status.changed',
                    action: UpdateAction::ITEM_ENGAGED,
                    ids: [$update->id],
                    data: ['source_id' => $update->source_id]
                );

                UpdatesRead::dispatch($update->user_id, 'engaged');
            }
        }
    }

    protected function activateUpdate(ExtractedEmail $update): void
    {
        $updatedModel = $update->fresh(['source']);
        $userForDto = \Illuminate\Support\Facades\Auth::user();
        $tz = $userForDto?->timezone ?? 'UTC';
        $stripEmojis = $userForDto?->preferences['appearance']['strip_emojis'] ?? false;
        $transformed = UpdateDTO::fromModel($updatedModel, null, $tz, $stripEmojis)->toArray();

        if (property_exists($this, 'updates')) {
            $this->updateNestedItemInCollection($this->updates, $updatedModel->id, $transformed);
        }

        // Spotlight and watchlist are separate collections and may not exist in updates.
        if (property_exists($this, 'spotlight')) {
            $this->updateNestedItemInCollection($this->spotlight, $updatedModel->id, $transformed);
        }

        if (property_exists($this, 'watchlist')) {
            $this->updateNestedItemInCollection($this->watchlist, $updatedModel->id, $transformed);
        }

        $this->update_item = $transformed;
    }

    private function updateNestedItemInCollection(array &$collection, int $id, array $newData): bool
    {
        foreach ($collection as $index => $item) {
            if (isset($item['id']) && $item['id'] == $id && (! isset($item['type']) || $item['type'] !== 'burst')) {
                $collection[$index] = array_merge($item, $newData);

                return true;
            }

            if (isset($item['type']) && $item['type'] === 'burst' && isset($item['items'])) {
                foreach ($item['items'] as $subIndex => $subItem) {
                    if (isset($subItem['id']) && $subItem['id'] == $id) {
                        $collection[$index]['items'][$subIndex] = array_merge($subItem, $newData);

                        return true;
                    }
                }
            }
        }

        return false;
    }

    protected function handleUpdateSelection(int|string $id): ?array
    {
        // Handle burst-prefixed string IDs by extracting the representative item ID
        if (is_string($id) && str_starts_with($id, 'burst-')) {
            $parts = explode('-', $id);
            $id = (int) end($parts);
        } else {
            $id = (int) $id;
        }

        if ($id <= 0) {
            return null;
        }
        try {
            $update = $this->findUpdateOrFail($id);
            $this->authorizeUpdate($update);
            $this->processUpdateRead($update);
            $this->activateUpdate($update);

            return $this->update_item; // array
        } catch (\Throwable $e) {
            $this->handleException(
                $e,
                'Update navigation failure',
                ['id' => $id]
            );

            return null;
        }
    }

    /**
     * Mark the update as played/read without opening the reader.
     */
    public function markPlayed(int|string $id): void
    {
        // Reader components disable row actions when unauthorized.
        if (property_exists($this, 'authorized') && ! $this->authorized) {
            return;
        }

        if (is_string($id) && str_starts_with($id, 'burst-')) {
            $parts = explode('-', $id);
            $id = (int) end($parts);
        } else {
            $id = (int) $id;
        }

        if ($id <= 0) {
            return;
        }

        try {
            $update = $this->findUpdateOrFail($id);
            $this->authorizeUpdate($update);
            $this->processUpdateRead($update);

            $user = auth()->user();
            $tz = $user?->timezone ?? 'UTC';
            $readData = [
                'read_at' => $update->read_at?->timezone($tz)->toIso8601String(),
                'engaged_at' => $update->engaged_at?->timezone($tz)->toIso8601String(),
            ];

            if (property_exists($this, 'updates') && is_array($this->updates)) {
                $this->updateNestedItemInCollection($this->updates, $update->id, $readData);
            }

            if (property_exists($this, 'spotlight') && is_array($this->spotlight)) {
                $this->updateNestedItemInCollection($this->spotlight, $update->id, $readData);
            }

            if (property_exists($this, 'watchlist') && is_array($this->watchlist)) {
                $this->updateNestedItemInCollection($this->watchlist, $update->id, $readData);
            }
        } catch (\Throwable $e) {
            $this->handleException(
                $e,
                'Mark played failure',
                ['id' => $id]
            );
        }
    }
}
