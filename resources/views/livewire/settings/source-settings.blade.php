<section class="w-full relative">

  <x-ui.settings.card :bare="$bare">

    {{-- Auto Tagging: the row and its status lines are one block, so the card draws no divider between them --}}
    <div>
    <x-ui.settings.row title="Describe my sources" description="Work out what each source is about and what kind of thing it is, so you can filter your sources by topic.">
      <x-slot:action>
        {{-- Turning on starts sending source information to a third party, so the switch
             must not move before the user has read what that is. Same capture-phase guard
             as "Clean subjects": Flux toggles ui-switch on its own click / Enter keydown /
             Space keyup, so those are intercepted before they reach the switch. Turning
             off needs no confirmation and goes through wire:model.live as usual. --}}
        <div class="flex flex-col"
          x-data="{
            askBeforeEnabling(event) {
              if ($wire.auto_tagging) return;
              event.preventDefault();
              event.stopPropagation();
              $wire.$call('openAutoTaggingModal');
            }
          }"
          x-on:click.capture="askBeforeEnabling($event)"
          x-on:keydown.enter.capture="askBeforeEnabling($event)"
          x-on:keyup.space.capture="askBeforeEnabling($event)">
          <flux:switch wire:model.live="auto_tagging" :disabled="! $auto_tagging && ! $this->aiHealthy" />
          <flux:error name="auto_tagging" />
        </div>
      </x-slot:action>
    </x-ui.settings.row>
    <x-ui.settings.ai-notice />
    @if ($this->needsProviderConsent)
      <div class="px-4 md:px-5 pb-4 flex flex-wrap items-center justify-between gap-2 text-xs text-zinc-400">
        <span>Your AI provider is now {{ $this->activeProvider->label() }}.</span>
        <flux:button size="sm" variant="ghost" type="button" wire:click="openAutoTaggingModal">
          Review &amp; accept
        </flux:button>
      </div>
    @endif
    @if ($this->isCeAdmin && $this->redescriptionProgress !== null)
      <div class="px-4 md:px-5 pb-4 flex flex-wrap items-center justify-between gap-2 text-xs text-zinc-400" wire:poll.5s="checkRedescription">
        <span>Describing again: {{ $this->redescriptionProgress['left'] }} of {{ $this->redescriptionProgress['total'] }} left</span>
      </div>
    @elseif ($this->isCeAdmin && $this->auto_tagging && $this->aiHealthy && ! $this->needsProviderConsent && $this->describedCount > 0)
      <div class="px-4 md:px-5 pb-4 flex flex-wrap items-center justify-between gap-2 text-xs text-zinc-400">
        <span>{{ $this->describedCount }} {{ \Illuminate\Support\Str::plural('source', $this->describedCount) }} described</span>
        <flux:button size="sm" variant="ghost" type="button" wire:click="openDescribeAgainModal">
          Describe again
        </flux:button>
      </div>
    @endif
    </div>

  </x-ui.settings.card>

  {{-- Consent: this is the text the user accepts, and the moment is recorded --}}
  <flux:modal wire:model="showAutoTaggingModal" class="max-w-md">
    <div class="space-y-6">
      <flux:heading size="lg">Describe my sources</flux:heading>

      {{-- Every field sent stays listed here; where descriptions come from is left to the docs page. --}}
      <div class="space-y-3">
        <flux:text>Neuplace will ask an AI model to give each source a topic, like Design or Finance.</flux:text>
        <flux:text><flux:text inline variant="strong">Sent:</flux:text> each source's name, web domain, type and public description. YouTube descriptions are read with your Google sign-in.</flux:text>
        <flux:text><flux:text inline variant="strong">Never sent:</flux:text> your messages, their subjects, sender addresses or your account.</flux:text>
        <flux:text>
          Topics are shared with everyone on this install.
          <flux:link href="https://neuplace.app/docs/auto-tagging/#what-auto-tagging-sends" target="_blank" rel="noopener noreferrer">Learn more</flux:link>
        </flux:text>
      </div>

      @if ($this->isCeAdmin && $this->describedCount > 0)
        @php
          $minutes = (int) ceil($this->describedCount / 30);
        @endphp
        <div class="space-y-2">
          <flux:field variant="inline">
            <flux:checkbox wire:model.live="describeAgain" />
            <flux:label>Also describe my {{ $this->describedCount }} existing {{ \Illuminate\Support\Str::plural('source', $this->describedCount) }} again</flux:label>
          </flux:field>
          @if ($describeAgain)
            <flux:text>
              About {{ $minutes }} {{ \Illuminate\Support\Str::plural('minute', $minutes) }}.{{ $this->activeProvider === \App\Enums\AiProvider::Gemini ? ' Google may charge for this.' : '' }}
            </flux:text>
          @endif
        </div>
      @endif

      <flux:error name="modalProvider" />

      <div class="flex justify-end gap-2">
        <flux:button wire:click="cancelAutoTagging" variant="ghost">Cancel</flux:button>
        <flux:button wire:click="confirmAutoTagging" variant="primary">Turn on</flux:button>
      </div>
    </div>
  </flux:modal>

  @if ($this->isCeAdmin)
    @php
      $describeMinutes = (int) ceil($this->describedCount / 30);
    @endphp
    <flux:modal wire:model="showDescribeAgainModal" class="max-w-md">
      <div class="space-y-6">
        <flux:heading size="lg">Describe sources again</flux:heading>

        <div class="space-y-2">
          <flux:text>
            Send {{ $this->describedCount }} {{ \Illuminate\Support\Str::plural('source', $this->describedCount) }} to {{ $this->activeProvider->label() }}. This takes about {{ $describeMinutes }} {{ \Illuminate\Support\Str::plural('minute', $describeMinutes) }}.
          </flux:text>
          <flux:text>Current topics stay until new ones arrive.</flux:text>
          @if ($this->activeProvider === \App\Enums\AiProvider::Gemini)
            <flux:text>Google may charge for this.</flux:text>
          @endif
        </div>

        <div class="flex justify-end gap-2">
          <flux:button wire:click="cancelDescribeAgain" variant="ghost">Cancel</flux:button>
          <flux:button wire:click="confirmDescribeAgain" variant="primary">Describe again</flux:button>
        </div>
      </div>
    </flux:modal>
  @endif
</section>
