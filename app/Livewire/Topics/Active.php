<?php

declare(strict_types=1);

namespace App\Livewire\Topics;

use App\Services\UpdateService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

class Active extends Component
{
    public string $keyPrefix = '';

    #[Computed]
    public function tags(): array
    {
        // Aside shows 5 tags while the strip shows 6; both share the same cache.
        return array_slice(app(UpdateService::class)->activeTagsForUser(Auth::user()), 0, 5);
    }

    #[On('ui.business.email.received')]
    #[On('business.list.status.changed')]
    #[On('business.update.status.changed')]
    #[On('business.source.marked_read')]
    public function refreshTags(): void
    {
        unset($this->tags);
    }

    public function render()
    {
        return view('livewire.topics.active', [
            'tags' => $this->tags,
        ]);
    }
}
