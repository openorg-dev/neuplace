<?php

declare(strict_types=1);

namespace App\Livewire\Aside;

use App\Services\AsidePreferenceService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

class Home extends Component
{
    public int $revision = 0;

    public string $keyPrefix = '';

    /**
     * @return array<int, array{type: string, enabled: bool, topics?: array<int, string>, title?: ?string}>
     */
    #[Computed]
    public function widgets(): array
    {
        return array_values(array_filter(
            app(AsidePreferenceService::class)->forUser(Auth::user()),
            fn (array $widget) => $widget['enabled'],
        ));
    }

    #[On('aside-preferences-updated')]
    public function refreshWidgets(): void
    {
        $this->revision++;
        unset($this->widgets);
    }

    public function render()
    {
        return view('livewire.aside.home', [
            'widgets' => $this->widgets,
        ]);
    }
}
