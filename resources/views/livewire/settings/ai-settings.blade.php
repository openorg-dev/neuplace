@php
  $state = $this->aiState;
  $selected = $this->selectedProvider;
  $origin = $state['origin'];
  $lastFour = $state['lastFour'];
  $hasEnvFallback = $state['hasEnvFallback'];
  $hasUndecryptableKey = $state['undecryptable'];
  $providerDescription = $state['active']
      ? 'Used for automatic source classification.'
      : 'Active: ' . $this->activeProvider->label() . '. Save to switch.';
  if ($connectionProblem) {
      $providerDescription = $connectionProblem->message($selected);
  }
  $removeConfirm = $state['active'] && $hasEnvFallback
      ? 'Remove the saved settings? The GEMINI_API_KEY from .env will take over.'
      : 'Remove the saved settings for ' . $selected->label() . '?';
@endphp

<section class="w-full relative space-y-6">
  <x-ui.settings.card>
    <form wire:submit="save" class="w-full divide-y divide-white/5">
      <x-ui.settings.row title="Provider" :description="$providerDescription">
        <x-slot:titleSuffix>
          @if ($connectionStatus)
            <flux:badge size="sm" :color="$connectionStatus->color()" inset="top bottom">{{ $connectionStatus->label() }}</flux:badge>
          @endif
        </x-slot:titleSuffix>
        <x-slot:action>
          <div class="w-full lg:w-80 space-y-1">
            <flux:select size="sm" wire:model.live="provider" class="w-full">
              @foreach (\App\Enums\AiProvider::cases() as $case)
                <option value="{{ $case->value }}">{{ $case->label() }}</option>
              @endforeach
            </flux:select>
            <flux:error name="provider" />
          </div>
        </x-slot:action>
      </x-ui.settings.row>

      @if ($selected->requiresKey())
        <x-ui.settings.row title="API key">
          <x-slot:descriptionSlot>
            @if ($hasUndecryptableKey)
              <flux:text variant="subtle">
                The saved key could not be decrypted. Enter a new key below.
              </flux:text>
            @elseif ($origin === 'settings' && $lastFour)
              <flux:text variant="subtle">
                <span class="font-mono">****{{ $lastFour }}</span>
              </flux:text>
            @elseif ($origin === 'env' && $lastFour)
              <flux:text variant="subtle">
                <span class="font-mono">****{{ $lastFour }}</span> from .env
              </flux:text>
            @else
              <flux:text variant="subtle">Not configured.</flux:text>
            @endif
          </x-slot:descriptionSlot>

          <x-slot:action>
            <div class="w-full lg:w-80 space-y-1">
              <flux:input
                size="sm"
                wire:model="apiKey"
                type="password"
                autocomplete="off"
                :placeholder="$origin === 'settings' ? 'Enter a new key to replace' : 'Paste your ' . $selected->label() . ' API key'"
              />
              <flux:error name="apiKey" />
            </div>
          </x-slot:action>
        </x-ui.settings.row>
      @endif

      @if ($selected->requiresUrl())
        <x-ui.settings.row title="Address" description="Example: http://host.docker.internal:11434">
          <x-slot:action>
            <div class="w-full lg:w-80 space-y-1">
              <flux:input
                size="sm"
                wire:model="url"
                type="url"
                autocomplete="off"
                placeholder="http://host.docker.internal:11434"
              />
              <flux:error name="url" />
            </div>
          </x-slot:action>
        </x-ui.settings.row>
      @endif

      <x-ui.settings.row
        title="Model"
        :description="$this->defaultModel ? 'Default: ' . $this->defaultModel : 'Example: llama3.2:3b'"
      >
        <x-slot:action>
          <div class="w-full lg:w-80 space-y-1">
            <flux:input
              size="sm"
              wire:model="model"
              type="text"
              autocomplete="off"
              :placeholder="$this->defaultModel ?? 'llama3.2:3b'"
            />
            <flux:error name="model" />
          </div>
        </x-slot:action>
      </x-ui.settings.row>

      <div class="flex flex-wrap items-center justify-end gap-2 px-4 py-4 md:px-5">
        @if ($origin === 'settings' || $hasUndecryptableKey)
          <flux:button
            size="sm"
            variant="danger"
            type="button"
            wire:click="remove"
            wire:confirm="{{ $removeConfirm }}"
          >
            Remove
          </flux:button>
        @endif

        <flux:button
          size="sm"
          variant="ghost"
          type="button"
          wire:click="testConnection"
        >
          Test connection
        </flux:button>

        <flux:button size="sm" variant="primary" type="submit">
          Save
        </flux:button>
      </div>
    </form>
  </x-ui.settings.card>

  {{-- The Provider row already gives the reason when the connection in use failed. --}}
  @if ($errorMessage && $errorMessage !== $connectionProblem?->message($selected))
    <x-ui.settings.card type="danger">
      <x-ui.settings.row title="AI settings error" :description="$errorMessage" type="danger" />
    </x-ui.settings.card>
  @endif

  @if ($flashMessage)
    <x-ui.settings.card type="success">
      <x-ui.settings.row title="AI settings" :description="$flashMessage" type="success" />
    </x-ui.settings.card>
  @endif
</section>
