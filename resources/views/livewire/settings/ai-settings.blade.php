@php
  $state = $this->aiState;
  $origin = $state['origin'];
  $lastFour = $state['lastFour'];
  $hasEnvFallback = $state['hasEnvFallback'];
  $hasUndecryptableKey = $state['undecryptable'];
  $removeConfirm = $hasEnvFallback
      ? 'Remove the saved AI key? The GEMINI_API_KEY from .env will take over.'
      : 'Remove the saved AI key? Automatic source tagging will stop until a new key is added.';
@endphp

<section class="w-full relative space-y-6">
  <x-ui.settings.card>
    <form wire:submit="save" class="w-full divide-y divide-white/5">
      <x-ui.settings.row title="Provider" description="Used for automatic source classification.">
        <x-slot:action>
          <flux:text>Google Gemini</flux:text>
        </x-slot:action>
      </x-ui.settings.row>

      <x-ui.settings.row title="API key">
        <x-slot:descriptionSlot>
          @if ($hasUndecryptableKey)
            <flux:text variant="subtle">
              The saved key could not be decrypted. Enter a new key below.
            </flux:text>
          @elseif ($origin === 'settings' && $lastFour)
            <flux:text variant="subtle">
              Saved in Settings (ending in <span class="font-mono">{{ $lastFour }}</span>). Leave blank to keep it.
            </flux:text>
          @elseif ($origin === 'env' && $lastFour)
            <flux:text variant="subtle">
              Using <code>GEMINI_API_KEY</code> from environment (ending in <span class="font-mono">{{ $lastFour }}</span>).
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
              :placeholder="$origin === 'settings' ? 'Enter a new key to replace' : 'Paste your Gemini API key'"
            />
            <flux:error name="apiKey" />
          </div>
        </x-slot:action>
      </x-ui.settings.row>

      <x-ui.settings.row
        title="Model"
        description="Optional. Leave blank to use the default ({{ $this->defaultModel }})."
      >
        <x-slot:action>
          <div class="w-full lg:w-80 space-y-1">
            <flux:input
              size="sm"
              wire:model="model"
              type="text"
              autocomplete="off"
              :placeholder="$this->defaultModel"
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

  @if ($errorMessage)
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
