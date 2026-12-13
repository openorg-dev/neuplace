<section class="w-full relative">

  <x-ui.settings.card :bare="$bare">

    {{-- Auto Tagging --}}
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
          <flux:switch wire:model.live="auto_tagging" :disabled="! \App\Services\Tagging\SourceClassificationDispatcher::isConfigured()" />
          <flux:error name="auto_tagging" />
        </div>
      </x-slot:action>
    </x-ui.settings.row>
    @if (! \App\Services\Tagging\SourceClassificationDispatcher::isConfigured())
      <p class="px-4 pb-3 text-xs text-zinc-500">
        @can('ce-admin')
          Set up AI in
          <flux:link
            href="{{ route('settings.index', ['page' => 'ai']) }}"
            x-on:click.prevent="window.dispatchEvent(new CustomEvent('settings-select', { detail: 'ai' }))"
          >Settings &gt; AI</flux:link>.
        @else
          The instance owner has not set up AI yet.
        @endcan
      </p>
    @elseif ($this->needsProviderConsent)
      <div class="px-4 pb-3 flex flex-wrap items-center justify-between gap-2 text-xs text-zinc-400">
        <span>Your AI provider is now {{ $this->activeProvider->label() }}.</span>
        <flux:button size="sm" variant="ghost" type="button" wire:click="openAutoTaggingModal">
          Review &amp; accept
        </flux:button>
      </div>
    @endif

  </x-ui.settings.card>

  {{-- Consent: this is the text the user accepts, and the moment is recorded --}}
  <flux:modal wire:model="showAutoTaggingModal" class="max-w-md">
    <div class="space-y-6">
      <div>
        <flux:heading size="lg">Describe my sources</flux:heading>
        <flux:description>
          This sends information about the sources you follow to {{ $this->modalAiProvider->recipient() }}, which works out how to describe them.
        </flux:description>
      </div>

      <div class="p-4 bg-zinc-800/50 rounded-xl space-y-3 border border-zinc-700/50">
        <div class="flex gap-3">
          <x-phosphor-sparkle class="size-6 text-zinc-500 flex-shrink-0" />
          <div>
            <p class="font-medium text-sm text-zinc-100">What you get</p>
            <p class="text-sm text-zinc-500">Each source gets a topic, like Design or Finance, and a kind, like Publication or Store. You can then filter your sources by either. When a source is unclear, it is left without one.</p>
          </div>
        </div>
        <div class="flex gap-3">
          <x-phosphor-paper-plane-tilt class="size-6 text-zinc-500 flex-shrink-0" />
          <div>
            <p class="font-medium text-sm text-zinc-100">What is sent</p>
            {{-- Keep the field list complete and explicit for compliance so readers know where each description is sourced from. --}}
            <p class="text-sm text-zinc-500">For each source: the name shown in Neuplace, its web domain, whether it is an email sender, a feed or a YouTube channel, and its public description. Descriptions come from the publisher's own site or feed; for newsletters on Substack or beehiiv, from the publication's page on that platform, found from the sender's address; for YouTube channels they come from YouTube, read with your Google sign-in. For email sources the displayed name is the sender name carried on the message.</p>
          </div>
        </div>
        <div class="flex gap-3">
          <x-phosphor-shield-check-fill class="size-6 text-zinc-500 flex-shrink-0" />
          <div>
            <p class="font-medium text-sm text-zinc-100">What is not sent</p>
            <p class="text-sm text-zinc-500">The contents of your messages, their subjects, sender addresses and your account. Each request describes one source and nothing else.</p>
          </div>
        </div>
        <div class="flex gap-3">
          <x-phosphor-stack-fill class="size-6 text-zinc-500 flex-shrink-0" />
          <div>
            <p class="font-medium text-sm text-zinc-100">Descriptions are shared on this install</p>
            <p class="text-sm text-zinc-500">Sources are common to everyone on this Neuplace install, so a description worked out once is used by everyone here who follows that source.</p>
          </div>
        </div>
      </div>

      <div class="flex justify-end gap-2">
        <flux:button wire:click="cancelAutoTagging" variant="ghost">Cancel</flux:button>
        <flux:button wire:click="confirmAutoTagging" variant="primary">Describe my sources</flux:button>
      </div>
    </div>
  </flux:modal>
</section>
