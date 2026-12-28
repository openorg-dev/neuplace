@php
  $settingsNavGroups = require resource_path('views/settings/partials/_nav-groups.php');
  $integrationsNeedAttention = auth()->check() && app(\App\Services\IntegrationHealthService::class)->needsAttention(auth()->user());
  $aiNeedsAttention = auth()->user()?->can('ce-admin') && app(\App\Services\Ai\AiConnectionHealth::class)->needsAttention();
@endphp

{{-- One list: the groups carry no heading, so a gap between them would only read as a stray space. --}}
<x-ui.aside.group>
  @foreach ($settingsNavGroups as $group)
    @foreach ($group['items'] as $item)
      <x-ui.aside.item
        active="$store.stackViewer.activeSettingsSection === '{{ $item['id'] }}'"
        click="const idx = $store.stackViewer.stack.findLastIndex((l) => l?.type === 'list' && l?.context === 'settings'); if (idx !== -1 && idx !== $store.stackViewer.stack.length - 1) $store.stackViewer.jumpTo(idx); window.dispatchEvent(new CustomEvent('settings-select', { detail: '{{ $item['id'] }}' }))"
      >
        {{ $item['label'] }}
        @if ($item['id'] === 'integrations' && $integrationsNeedAttention)
          <x-slot:trailing>
            <x-ui.settings.attention-mark />
          </x-slot:trailing>
        @endif
        @if ($item['id'] === 'media-screen')
          <x-slot:trailing>
            <flux:badge size="sm" color="zinc">Beta</flux:badge>
          </x-slot:trailing>
        @endif
        @if ($item['id'] === 'system')
          {{-- One trailing slot: the AI attention mark and the update badge share it. --}}
          <x-slot:trailing>
            <x-ui.settings.attention-mark :show="$aiNeedsAttention" event="ai-attention-changed" />
            @if (auth()->user()?->can('ce-admin') && app(\App\Services\Ce\CeUpdateService::class)->isUpdateAvailable())
              <flux:badge size="sm" color="blue">Update</flux:badge>
            @endif
          </x-slot:trailing>
        @endif
      </x-ui.aside.item>
    @endforeach
  @endforeach
</x-ui.aside.group>

<x-slot:footer>
  {{-- Kept in the fixed footer above Logout so Trash stays visible without scrolling. --}}
  <x-ui.aside.item click="Livewire.dispatch('ui.stack.push', { type: 'list', context: 'trash', title: 'Trash', icon: 'trash', url: '{{ route('trash.viewer') }}' })">
    <x-slot:leading>
      <x-phosphor-trash-simple class="size-4 shrink-0" />
    </x-slot:leading>
    Trash
  </x-ui.aside.item>
  {{-- Submits #logout-form defined in the layout. --}}
  <x-ui.aside.item variant="nav-danger" click="document.getElementById('logout-form').submit()">
    <x-slot:leading>
      <x-phosphor-sign-out class="size-4 shrink-0" />
    </x-slot:leading>
    Logout
  </x-ui.aside.item>
</x-slot:footer>
