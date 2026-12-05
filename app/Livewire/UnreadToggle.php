<?php

namespace App\Livewire;

use Illuminate\Support\Facades\Cookie;
use Livewire\Component;

class UnreadToggle extends Component
{
    public bool $showUnreadOnly = false;

    public function mount()
    {
        $this->showUnreadOnly = filter_var(Cookie::get('showUnreadOnly', false), FILTER_VALIDATE_BOOLEAN);
    }

    public function toggleUnread()
    {
        $this->showUnreadOnly = ! $this->showUnreadOnly;

        $this->updatedShowUnreadOnly();
    }

    public function updatedShowUnreadOnly()
    {
        // Cookie’ye sadece "true" veya "false" string yaz
        Cookie::queue(
            'showUnreadOnly',
            $this->showUnreadOnly ? 'true' : 'false',
            60 * 24 * 30
        );

        $this->dispatch('ui.show.unread.filter.updated', filter: $this->showUnreadOnly);
    }

    public function render()
    {
        return view('livewire.unread-toggle');
    }
}
