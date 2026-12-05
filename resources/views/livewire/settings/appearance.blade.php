<?php

use Livewire\Volt\Component;
use Livewire\WithFileUploads;
use Illuminate\Support\Facades\Storage;
use App\Traits\WithAuthorizationChecks;

new class extends Component {
  use WithFileUploads, WithAuthorizationChecks;

  public $background;
  public $showBackground = true;
  public $status = '';

  /**
   * 🌌 Initialize the component state.
   */
  public function mount()
  {
    $prefs = auth()->user()->preferences['appearance'] ?? [];
    $this->showBackground = $prefs['show_background'] ?? true;
  }

  /**
   * 🔄 Toggle the background visibility.
   */
  public function updatedShowBackground()
  {
    $this->checkRateLimit('settings_update_appearance', 30, 60);
    $user = auth()->user();
    $prefs = $user->preferences ?? [];
    $prefs['appearance']['show_background'] = $this->showBackground;

    $user->update(['preferences' => $prefs]);

    \Illuminate\Support\Facades\Cache::forget("user_{$user->id}_bg_url");

    $this->status = $this->showBackground
      ? __('Dashboard atmosphere activated. ✨')
      : __('Clean mode activated. Background hidden. ✨');

    // If we just turned it ON, use the current URL, otherwise send empty string
    $this->dispatch('background-updated', url: $user->background_image_url);
  }

  public function updatedBackground()
  {
      $this->save();
  }

  /**
   * 🌌 Save the new background image.

   */
  public function save()
  {
    $this->checkRateLimit('settings_upload_background', 10, 60);
    $this->validate([
      'background' => [
        'required',
        'image',
        'mimes:jpg,jpeg,png,webp,gif',
        'max:10240', // 10MB Max
        'dimensions:max_width=5000,max_height=5000', // Prevent memory exhaustion
      ],
    ], [
      'background.image' => __('The file must be a valid image.'),
      'background.mimes' => __('Only JPG, PNG, WEBP, and GIF formats are allowed for atmospheric layers.'),
      'background.dimensions' => __('Image resolution is too high. Max allowed is 5000x5000 pixels.'),
      'background.max' => __('Image size must not exceed 10MB.'),
    ]);

    // Create directory if not exists
    if (!Storage::disk('public')->exists('backgrounds')) {
      Storage::disk('public')->makeDirectory('backgrounds');
    }

    $path = $this->background->store('backgrounds', 'public');

    $user = auth()->user();
    $prefs = $user->preferences ?? [];

    // 🗑 Delete old custom background if exists
    $oldPath = $prefs['appearance']['background_image_path'] ?? null;
    if ($oldPath) {
      Storage::disk('public')->delete($oldPath);
    }

    $prefs['appearance']['background_image_path'] = $path;
    $prefs['appearance']['show_background'] = true; // Automatically show if uploaded new
    $this->showBackground = true;

    $user->update(['preferences' => $prefs]);

    \Illuminate\Support\Facades\Cache::forget("user_{$user->id}_bg_url");

    $this->background = null;
    $this->status = __('Intelligence background updated successfully! ✨');

    $this->dispatch('background-updated', url: $user->background_image_url);
  }

  /**
   * 🔄 Revert to the industrial system default.
   */
  public function resetToDefault()
  {
    $this->checkRateLimit('settings_reset_background', 10, 60);
    $user = auth()->user();
    $prefs = $user->preferences ?? [];

    $oldPath = $prefs['appearance']['background_image_path'] ?? null;
    if ($oldPath) {
      Storage::disk('public')->delete($oldPath);
    }

    unset($prefs['appearance']['background_image_path']);
    $prefs['appearance']['show_background'] = true;
    $this->showBackground = true;

    $user->update(['preferences' => $prefs]);

    \Illuminate\Support\Facades\Cache::forget("user_{$user->id}_bg_url");

    $this->status = __('Restored to system default. ✨');
    $this->dispatch('background-updated', url: $user->background_image_url);
  }
}; ?>

<section class="w-full" x-data="{ uploading: false }" x-on:livewire-upload-start="uploading = true"
  x-on:livewire-upload-finish="uploading = false">

  <x-ui.settings.card>
    
    {{-- Dashboard Background Row --}}
    <x-ui.settings.row title="{{ __('Dashboard background') }}" description="{{ __('Enable or disable the atmospheric dashboard background.') }}">
      <x-slot:action>
        <div class="flex items-center gap-4">
          <flux:switch wire:model.live="showBackground" data-testid="clean-mode-toggle" />
          
          <div class="hidden">
            <flux:button variant="ghost" size="sm" wire:click="resetToDefault"
              wire:confirm="{{ __('Revert to the default space background?') }}">
              {{ __('Reset') }}
            </flux:button>

            <label for="background_upload" class="cursor-pointer">
              <input type="file" id="background_upload" wire:model="background" class="hidden" accept="image/*"
                x-ref="fileInput">
              <flux:button as="span" variant="filled" size="sm" icon="camera" x-on:click="$refs.fileInput.click()">
                <span x-show="!uploading">{{ __('Upload') }}</span>
                <span x-show="uploading">{{ __('Uploading...') }}</span>
              </flux:button>
            </label>
          </div>
        </div>
      </x-slot:action>
    </x-ui.settings.row>

  </x-ui.settings.card>

  @error('background')
    <div class="mt-4 flex items-center gap-2 p-3 bg-red-500/10 border border-red-500/20 rounded-xl animate-fade-in">
      <x-phosphor-warning-fill class="size-4 text-red-400" />
      <flux:text size="sm" color="red">{{ $message }}</flux:text>
    </div>
  @enderror

  @if ($status)
    <div class="mt-4 flex items-center gap-2 p-3 bg-teal-500/10 border border-teal-500/20 rounded-xl animate-fade-in">
      <x-phosphor-sparkle-fill class="size-4 text-teal-400" />
      <flux:text size="sm" color="teal">{{ $status }}</flux:text>
    </div>
  @endif

</section>