  <div class="flex flex-col gap-10">

    {{-- Gmail Section --}}
    <x-ui.settings.group>
      <x-ui.settings.group-title>Gmail</x-ui.settings.group-title>
      <x-ui.settings.card>
        @php
          $gmailDesc = 'Connect your Google account to enable email synchronization.';
          if ($gmailProblem) $gmailDesc = $gmailProblem->description('gmail');
          elseif ($gmailActive) $gmailDesc = 'Your Gmail account is actively syncing emails.';
          elseif ($gmailPending) $gmailDesc = 'Your Gmail setup is incomplete. Please finish the process to start syncing.';
        @endphp
        <x-ui.settings.row title="Account connection" :description="$gmailDesc" :hideTitleOnMobile="true">
        <x-slot:titleSuffix>
          @if ($gmailProblem)
            <flux:badge size="sm" color="orange" inset="top bottom" class="flex items-center gap-1">
              <x-phosphor-warning-fill class="size-3" /> {{ $gmailProblem->label() }}
            </flux:badge>
          @elseif ($gmailActive)
            <flux:badge size="sm" color="emerald" inset="top bottom">Connected</flux:badge>
          @elseif ($gmailPending)
            <flux:badge size="sm" color="orange" inset="top bottom" class="flex items-center gap-1">
              <x-phosphor-warning-fill class="size-3" /> Setup Incomplete
            </flux:badge>
          @else
            <flux:badge size="sm" color="orange" inset="top bottom">Not connected</flux:badge>
          @endif
        </x-slot:titleSuffix>
        <x-slot:action>
          <div class="flex items-center gap-4">
            @if ($gmailProblem)
              <flux:button size="sm" href="{{ route('google.connect', ['scope' => 'basic']) }}" variant="primary" target="_top">Reconnect</flux:button>
            @endif
            @if ($gmailActive || $gmailPending)
              @if ($gmailPending && ! $gmailProblem)
                <flux:button size="sm" href="{{ route('integrations.gmail') }}" variant="primary" target="_top">Complete Setup</flux:button>
              @endif
              <form action="{{ route('integration.pause', ['provider' => 'gmail']) }}" method="POST" target="_top">
                @csrf
                <flux:button type="submit" size="sm" variant="filled">Disconnect</flux:button>
              </form>
            @elseif (! $gmailProblem)
              <flux:button size="sm" href="{{ route('google.connect', ['scope' => 'basic']) }}" variant="primary" target="_top">Connect</flux:button>
            @endif
          </div>
        </x-slot:action>
      </x-ui.settings.row>

      </x-ui.settings.card>
    </x-ui.settings.group>

    {{-- Gmail categories: their own block, so the switches don't read as part of the connection --}}
    @if ($gmailActive)
      <x-ui.settings.group>
        <x-ui.settings.group-title>Gmail categories</x-ui.settings.group-title>
        <x-ui.settings.card>
          <livewire:integrations.gmail-category-selection wire:key="gmail-category-settings" :is-onboarding="false" :integration="$gmailIntegration" />
        </x-ui.settings.card>
      </x-ui.settings.group>
    @endif

    {{-- YouTube Section --}}
    <x-ui.settings.group>
      <x-ui.settings.group-title>YouTube</x-ui.settings.group-title>
      <x-ui.settings.card>
        @php
          $ytDesc = 'Connect your YouTube account to import your subscriptions as RSS sources.';
          if ($youtubeProblem) $ytDesc = $youtubeProblem->description('youtube');
          elseif ($youtubeActive) $ytDesc = 'Your YouTube subscriptions are actively synced as RSS sources.';
          elseif ($youtubePending) $ytDesc = 'Your YouTube setup is incomplete. Please finish the process to import subscriptions.';
          elseif ($youtubePaused) $ytDesc = 'YouTube is paused. No new videos arrive until you resume.';
        @endphp
        <x-ui.settings.row title="Account connection" :description="$ytDesc" :hideTitleOnMobile="true">
        <x-slot:titleSuffix>
          @if ($youtubeProblem)
            <flux:badge size="sm" color="orange" inset="top bottom" class="flex items-center gap-1">
              <x-phosphor-warning-fill class="size-3" /> {{ $youtubeProblem->label() }}
            </flux:badge>
          @elseif ($youtubeActive)
            <flux:badge size="sm" color="emerald" inset="top bottom">Connected</flux:badge>
          @elseif ($youtubePending)
            <flux:badge size="sm" color="orange" inset="top bottom" class="flex items-center gap-1">
              <x-phosphor-warning-fill class="size-3" /> Setup Incomplete
            </flux:badge>
          @elseif ($youtubePaused)
            <flux:badge size="sm" color="zinc" inset="top bottom">Paused</flux:badge>
          @else
            <flux:badge size="sm" color="orange" inset="top bottom">Not connected</flux:badge>
          @endif
        </x-slot:titleSuffix>
        <x-slot:action>
          <div class="flex items-center gap-4">
            @if ($youtubeProblem)
              <flux:button size="sm" href="{{ route('google.connect', ['scope' => 'youtube']) }}" variant="primary" target="_top">Reconnect</flux:button>
              @if ($youtubeActive || $youtubePending)
                <flux:modal.trigger name="youtube-disconnect">
                  <flux:button size="sm" variant="filled">Pause</flux:button>
                </flux:modal.trigger>
              @endif
            @elseif ($youtubePaused)
              {{-- Pause preserves the token; Resume restarts the import without going through OAuth. --}}
              <form action="{{ route('integration.resume', ['provider' => 'youtube']) }}" method="POST" target="_top">
                @csrf
                <flux:button type="submit" size="sm" variant="primary">Resume</flux:button>
              </form>
            @elseif ($youtubeActive || $youtubePending)
              @if ($youtubePending)
                <flux:button size="sm" href="{{ route('integrations.youtube') }}" variant="primary" target="_top">Complete Setup</flux:button>
              @endif
              <flux:modal.trigger name="youtube-disconnect">
                <flux:button size="sm" variant="filled">Pause</flux:button>
              </flux:modal.trigger>
            @else
              <flux:button size="sm" href="{{ route('google.connect', ['scope' => 'youtube']) }}" variant="primary" target="_top">Connect</flux:button>
            @endif
          </div>
        </x-slot:action>
      </x-ui.settings.row>
      </x-ui.settings.card>
      @if ($youtubeCleanupNote)
        <flux:text class="px-6">
          {{ $youtubeCleanupNote }}
          @if ($youtubePaused)
            {{-- Inline flux:text does not set data-color itself; the link needs it to take the colour. --}}
            <flux:text inline color="red" data-color="red"><flux:link href="#" role="button" x-data x-on:click.prevent="$dispatch('modal-show', { name: 'youtube-remove-channels' })">{{ __('Remove all channels') }}</flux:link></flux:text>
          @endif
        </flux:text>
      @endif
    </x-ui.settings.group>

    {{-- Danger Zone / Account Access --}}
    @if ($gmailIntegration || $youtubeIntegration)
      <x-ui.settings.group>
        <x-ui.settings.group-title>Account Access</x-ui.settings.group-title>
        <x-ui.settings.card type="danger">
          <x-ui.settings.row type="danger" title="Revoke all Google permissions" description="Disabling both Gmail and YouTube sync simultaneously.">
          <x-slot:action>
            <flux:modal.trigger name="confirm-google-disconnection">
              <flux:button size="sm" variant="danger">Revoke Access</flux:button>
            </flux:modal.trigger>
          </x-slot:action>
        </x-ui.settings.row>
        </x-ui.settings.card>
      </x-ui.settings.group>
    @endif

  </div>

  {{-- Disconnect Modal --}}
  <flux:modal name="confirm-google-disconnection" class="max-w-lg">
    <form action="{{ route('google.disconnect') }}" method="POST" target="_top" class="space-y-6">
      @csrf
      <div>
        <flux:heading size="lg">{{ __('Disconnect Google Account?') }}</flux:heading>
        <flux:subheading>
          {{ __('Are you sure you want to disconnect your Google account? All synced data will remain, but no new emails will be processed until you reconnect.') }}
        </flux:subheading>
      </div>

      <div class="flex justify-end space-x-2">
        <flux:modal.close>
          <flux:button variant="filled">{{ __('Cancel') }}</flux:button>
        </flux:modal.close>

        <flux:button variant="danger" type="submit">{{ __('Disconnect') }}</flux:button>
      </div>
    </form>
  </flux:modal>

  {{-- YouTube Disconnect Modal --}}
  <flux:modal name="youtube-disconnect" class="max-w-md">
    <form action="{{ route('integration.pause', ['provider' => 'youtube']) }}" method="POST" target="_top" class="space-y-6"
      x-data="{ mode: 'pause' }">
      @csrf
      <div>
        <flux:heading size="lg">{{ __('Pause YouTube?') }}</flux:heading>
        <flux:subheading>
          {{ __('Choose what happens to the channels you imported.') }}
        </flux:subheading>
      </div>

      {{-- Pause is preselected.
           ui-radio-group does not submit a native form field, so the choice is
           mirrored into a hidden input. --}}
      <input type="hidden" name="mode" x-bind:value="mode">
      <flux:radio.group x-model="mode" class="flex-col">
        <flux:radio value="pause" :label="__('Pause')"
          :description="__('Keep your channels and past videos. No new videos arrive until you resume. After 30 days, channel icons and descriptions are cleared; they come back when you resume.')" />
        <flux:radio value="remove" :label="__('Remove channels')"
          :description="__('Your YouTube channels and their videos are removed from Neuplace. This can\'t be undone; resuming imports your subscriptions again.')" />
      </flux:radio.group>

      <div class="flex justify-end gap-2">
        <flux:modal.close>
          <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
        </flux:modal.close>

        <flux:button type="submit" variant="primary">{{ __('Confirm') }}</flux:button>
      </div>
    </form>
  </flux:modal>

  {{-- Remove channels after YouTube was already paused --}}
  @if ($youtubePaused && $youtubeCleanupNote)
    <flux:modal name="youtube-remove-channels" class="max-w-md">
      <form action="{{ route('integration.pause', ['provider' => 'youtube']) }}" method="POST" target="_top" class="space-y-6">
        @csrf
        <input type="hidden" name="mode" value="remove">
        <div>
          <flux:heading size="lg">{{ __('Remove all YouTube channels?') }}</flux:heading>
          <flux:subheading>
            {{ __('Your YouTube channels and their videos are removed from Neuplace. This can\'t be undone; resuming imports your subscriptions again.') }}
          </flux:subheading>
        </div>

        <div class="flex justify-end gap-2">
          <flux:modal.close>
            <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
          </flux:modal.close>

          <flux:button type="submit" variant="danger">{{ __('Remove channels') }}</flux:button>
        </div>
      </form>
    </flux:modal>
  @endif

  <style @cspNonce>
    dialog {
      position: absolute !important;
      top: 100px !important;
      margin-top: 0 !important;
    }
  </style>
