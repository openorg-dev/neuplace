<?php

use Illuminate\Support\Facades\Auth;
use Livewire\Volt\Component;

new class extends Component {
  public string $name = '';

  /**
   * Mount the component.
   */
  public function mount(): void
  {
    $this->name = Auth::user()->name;
  }

  /**
   * Update the profile information for the currently authenticated user.
   */
  public function updateProfileInformation(): void
  {
    $user = Auth::user();

    $validated = $this->validate([
      'name' => ['required', 'string', 'max:255'],
    ]);

    $user->fill($validated);
    $user->save();

    $this->dispatch('profile-updated', name: $user->name);
  }
}; ?>

<section class="w-full">
  <x-ui.settings.card>
    <form method="post" wire:submit="updateProfileInformation" class="w-full divide-y divide-white/5">
      @csrf
      

      <!-- Email Row -->
      <x-ui.settings.row title="{{ __('Email') }}">
        <x-slot:descriptionSlot>
          <div class="flex flex-wrap items-center gap-2 min-w-0">
            <flux:text class="font-medium text-sm text-zinc-200 truncate">{{ auth()->user()->email }}</flux:text>
            <flux:badge size="sm" color="green" inset="top bottom">{{ __('Verified') }}</flux:badge>
          </div>
        </x-slot:descriptionSlot>
        <x-slot:action>
          <flux:text variant="subtle" class="text-sm">{{ __('Managed by Google') }}</flux:text>
        </x-slot:action>
      </x-ui.settings.row>

      @if (false)
      <!-- Name Row -->
      <x-ui.settings.row title="{{ __('Name') }}" description="{{ __('Your public display name.') }}">
        <x-slot:action>
          <div class="w-full lg:w-80">
            <flux:input size="sm"  wire:model="name" type="text" required autocomplete="name" />
          </div>
        </x-slot:action>
      </x-ui.settings.row>

      <!-- Save Button Row -->
      <div class="flex items-center justify-end px-6 py-4 md:px-5 gap-4">
        <x-ui.action-message class="me-3" on="profile-updated">
          {{ __('Saved.') }}
        </x-ui.action-message>
        <flux:button size="sm" variant="filled" type="submit">{{ __('Save Changes') }}</flux:button>
      </div>
      @endif

    </form>

    <x-ui.settings.row title="{{ __('Time zone') }}" description="{{ __('Detected automatically from your browser.') }}">
      <x-slot:action>
        <flux:text>{{ auth()->user()->timezone ?? 'UTC' }}</flux:text>
      </x-slot:action>
    </x-ui.settings.row>
  </x-ui.settings.card>

  <div class="mt-10">
    <livewire:settings.delete-user-form />
  </div>
</section>