<?php

namespace App\Livewire;

use App\Traits\DispatchableNotifications;
use Livewire\Attributes\On;
use Livewire\Component;

class ToastCenter extends Component
{
    use DispatchableNotifications;

    public array $toasts = [];

    #[On('ui.notify')]
    public function notify(string $message, string $type = 'system.info'): void
    {
        $this->notifyUser(
            type: $type,
            message: $message,
            displayMode: 'toast'
        );
    }

    public function dismiss(int $id): void
    {
        $this->toasts = array_filter($this->toasts, fn ($t) => $t['id'] !== $id);
    }

    public function render()
    {
        return view('livewire.toast-center');
    }
}
