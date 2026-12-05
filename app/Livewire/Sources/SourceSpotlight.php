<?php

namespace App\Livewire\Sources;

use App\Recon\DTO\ReconContext;
use App\Recon\ReconEngine;
use Livewire\Component;

class SourceSpotlight extends Component
{
    public array $sources = [];

    public function mount(): void
    {
        $this->loadSources();
    }

    public function loadSources(): void
    {
        $user = auth()->user();
        if (! $user) {
            return;
        }

        $context = new ReconContext(user: $user);
        $result = app(ReconEngine::class)->runModule('source-spotlight', $user, $context);

        $this->sources = $result?->signals ?? [];
    }

    public function render()
    {
        return view('livewire.sources.source-spotlight');
    }
}
