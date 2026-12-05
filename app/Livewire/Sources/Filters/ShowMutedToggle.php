<?php

namespace App\Livewire\Sources\Filters;

use Illuminate\Support\Facades\Cookie;
use Livewire\Component;

class ShowMutedToggle extends Component
{
    public bool $showDisabledSources = true;

    public function mount()
    {
        $this->showDisabledSources = filter_var(Cookie::get('showDisabledSources', true), FILTER_VALIDATE_BOOLEAN);
    }

    public function toggleShowMuted()
    {
        $this->showDisabledSources = ! $this->showDisabledSources;

        $this->updatedShowDisabledSources();
    }

    public function updatedShowDisabledSources()
    {
        Cookie::queue(
            'showDisabledSources',
            $this->showDisabledSources ? 'true' : 'false',
            60 * 24 * 30
        );

        $this->dispatch('ui.source.filter.updated', showDisabledSources: $this->showDisabledSources);
    }

    public function render()
    {
        return view('livewire.sources.filters.show-muted-toggle');
    }
}
