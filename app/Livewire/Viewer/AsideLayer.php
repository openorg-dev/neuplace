<?php

namespace App\Livewire\Viewer;

use Illuminate\Support\Str;
use Livewire\Component;

class AsideLayer extends Component
{
    public string $aside;

    public string $title = 'Browse';

    public ?string $listHeading = null;

    public ?string $listIcon = null;

    public ?string $componentName = null;

    public array $componentProps = [];

    public string $layerKeyPrefix = '';

    public function mount(string $aside): void
    {
        $def = config("asides.asides.{$aside}");

        abort_unless(is_array($def) && ! empty($def['component']) && empty($def['requires']), 404);

        $this->aside = $aside;
        $this->title = 'Browse';
        $this->listHeading = $def['heading'] ?? null;
        $this->listIcon = $def['icon'] ?? null;
        $this->componentName = $def['component'];
        $this->componentProps = $def['props'] ?? [];

        $layerKey = (string) request('layerKey', Str::random(6));
        $this->layerKeyPrefix = 'layer-'.preg_replace('/[^a-zA-Z0-9_-]/', '', $layerKey).'-';
    }

    protected function resolveLayout(): string
    {
        $layoutMode = request()->route()?->defaults['layout'] ?? 'app';

        return "components.layouts.$layoutMode";
    }

    public function render()
    {
        return view('livewire.viewer.aside-layer')
            ->layout($this->resolveLayout());
    }
}
