<?php

// app/Livewire/Concerns/HandlesSourceSelection.php

namespace App\Livewire\Concerns;

use App\Traits\DispatchableNotifications;

trait HandlesSourceSelection
{
    use DispatchableNotifications;

    /**
     * Global source selection method
     */
    public function selectSource($sourceId)
    {
        try {
            if (property_exists($this, 'selectedSource')) {
                $this->selectedSource = $sourceId;
            }

            $this->dispatch('source-selected', [
                'sourceId' => $sourceId,
                'component' => static::class,
            ]);
        } catch (\Exception $e) {
            $this->notifyUser(
                type: 'source.selection.failed',
                message: 'Selection failed: '.$e->getMessage(),
                displayMode: 'toast'
            );
        }
    }

    public function selectSourceGlobal($data)
    {
        return $this->selectSource($data['sourceId']);
    }
}
