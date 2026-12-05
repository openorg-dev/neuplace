<?php

namespace App\Traits\Updates;

use App\Services\BulkActionService;
use App\Traits\DispatchableNotifications;
use Illuminate\Support\Facades\Log;

/**
 * Trait Selectable
 *
 * Provides selection management for Livewire components.
 * Allows toggling items, retrieving selected items, counting selection,
 * checking if any items are selected, and deleting selected items using bulk actions.
 *
 * Requires a $selectedItems property in the component using this trait:
 *
 * protected array $selectedItems = [];
 */
trait Selectable
{
    use DispatchableNotifications;

    private ?BulkActionService $bulkActionService = null;

    /**
     * Initialize the bulk action service.
     * Should be called from the component's mount or initialize method.
     */
    public function initializeSelectable(): void
    {
        $this->bulkActionService = app(BulkActionService::class);
    }

    /**
     * Toggle selection state of an item.
     *
     * @param  string  $type  Type/category of the item (e.g., 'updates', 'sources')
     * @param  int  $id  ID of the item
     * @param  bool  $checked  True to select, false to deselect
     */
    // public function toggleItem(string $type, int $id, bool $checked): void
    // {
    //   try {

    //     \Log::debug('[BaseUpdates] toggleItem start', [
    //               'type' => $type,
    //               'id' => $id,
    //               'checked' => $checked,
    //               'selectedItems_before' => $this->selectedItems,
    //           ]);

    //     if (!isset($this->selectedItems[$type])) {
    //       $this->selectedItems[$type] = [];
    //     }

    //     if ($checked) {
    //       if (!in_array($id, $this->selectedItems[$type])) {
    //         $this->selectedItems[$type][] = $id;
    //       }
    //     } else {
    //       $this->selectedItems[$type] = array_filter(
    //         $this->selectedItems[$type],
    //         fn($itemId) => $itemId !== $id
    //       );
    //       $this->selectedItems[$type] = array_values($this->selectedItems[$type]);
    //     }

    //     if (empty($this->selectedItems[$type])) {
    //       unset($this->selectedItems[$type]);
    //     }
    //   } catch (\Throwable $e) {
    //     $this->handleException($e, 'Toggle item failed', [
    //       'type'    => $type,
    //       'id'      => $id,
    //       'checked' => $checked,
    //       'method'  => __METHOD__,
    //     ]);
    //   }
    // }

    public function toggleItem(string $type, int $id, bool $checked): void
    {
        try {

            if (! isset($this->selectedItems[$type])) {
                $this->selectedItems[$type] = [];
            }

            if ($checked) {
                if (! in_array($id, $this->selectedItems[$type])) {
                    $this->selectedItems[$type][] = $id;
                }
            } else {
                $beforeCount = count($this->selectedItems[$type]);
                $this->selectedItems[$type] = array_filter(
                    $this->selectedItems[$type],
                    fn ($itemId) => $itemId !== $id
                );
                $this->selectedItems[$type] = array_values($this->selectedItems[$type]);
                $afterCount = count($this->selectedItems[$type]);
            }

            if (empty($this->selectedItems[$type])) {
                unset($this->selectedItems[$type]);
            }

        } catch (\Throwable $e) {
            \Log::error('[BaseUpdates] toggleItem failed', [
                'error' => $e->getMessage(),
                'type' => $type,
                'id' => $id,
                'checked' => $checked,
            ]);
            throw $e;
        }
    }

    /**
     * Delete all selected items of a given type.
     */
    #[On('delete-selected-recently-read')]
    public function deleteSelected(string $type = 'updates', bool $suppressToast = false, ?string $clientToastId = null): void
    {
        try {
            $selectedIds = $this->getSelected($type);

            if (empty($selectedIds)) {
                $this->dismissClientToast($clientToastId);
                $notificationType = ($type === 'sources') ? 'source.selection_empty' : 'update.selection_empty';
                $this->notifyUser(
                    type: $notificationType,
                    message: 'No items selected',
                    displayMode: 'toast'
                );

                return;
            }

            $result = $this->bulkActionService->process($type, 'delete', $selectedIds);

            if ($result['failed'] === 0) {
                $this->removeDeletedItems($selectedIds);

                $this->dispatchItemsRemoved($selectedIds);
                $this->dispatchItemsBulkActionComplete($selectedIds);

                $successType = ($type === 'sources') ? 'source.delete.completed' : 'update.delete.completed';
                $this->dispatchCompleted("{$result['success']} items deleted successfully", [], $successType, suppressToast: $suppressToast);
            }

            unset($this->selectedItems[$type]);
        } catch (\Throwable $e) {
            $this->dismissClientToast($clientToastId);
            Log::error('Bulk delete failed', ['error' => $e->getMessage()]);
            $errorType = ($type === 'sources') ? 'source.delete.failed' : 'update.delete.failed';
            $this->notifyUser(
                type: $errorType,
                message: 'Delete operation failed',
                displayMode: 'toast'
            );
        }
    }

    /**
     * Remove deleted items from the local updates collection.
     * Preserves model instances and recreates a fresh collection.
     */
    private function removeDeletedItems(array $deletedIds): void
    {
        // $filtered = $this->updates->filter(function ($update) use ($deletedIds) {
        //   return !in_array($update->id, $deletedIds);
        // });

        // $this->updates = $filtered->values();

        $this->updates = array_values(array_filter($this->updates, function ($update) use ($deletedIds) {

            if (is_array($update)) {
                $id = $update['id'] ?? null;
            } elseif (is_object($update)) {
                $id = $update->id ?? null;
            } else {
                return false;
            }

            return ! in_array($id, $deletedIds, true);
        }));
    }

    /**
     * Get all selected item IDs of a given type.
     */
    public function getSelected(string $type): array
    {
        return $this->selectedItems[$type] ?? [];
    }

    /**
     * Get the count of selected items for a given type.
     */
    public function getSelectedCount(string $type): int
    {
        return count($this->getSelected($type));
    }

    /**
     * Check if there are any selected items for a given type.
     */
    public function hasSelection(string $type): bool
    {
        return ! empty($this->getSelected($type));
    }
}
