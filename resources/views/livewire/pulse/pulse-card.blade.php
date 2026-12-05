<div class="w-full">
  @if($insight && !empty($insight['full_sentence']))

    <div x-data="{ show: true }" x-show="show" x-transition
      class="flex flex-col bg-teal-700/10 border border-zinc-800/50 rounded-xl py-4 px-8 relative group/pulse">

      <div class="flex items-center justify-between w-full">

        <div class="flex items-center gap-3">
          {{-- Primary Sentence (The Signal) --}}
          <div class="flex items-center gap-2">
            @if($insight['icon'])
              <x-dynamic-component :component="'phosphor-' . $insight['icon']" class="size-5 text-teal-400" />
            @endif
            <flux:heading size="lg">{{ $insight['full_sentence'] }}</flux:heading>
          </div>

          {{-- Rationale (Explainable Intelligence) --}}
          @if($insight['rationale'])
            <div
              class="flex items-center gap-1.5 opacity-80 decoration-teal-500/30 underline underline-offset-4 decoration-dotted">
              <flux:text variant="subtle" size="sm">{{ $insight['rationale'] }}</flux:text>
            </div>
          @endif
        </div>

        {{-- Actions --}}
        @if(!empty($insight['actions']))
          <div class="flex items-center gap-2">
            @foreach($insight['actions'] as $action)
              <flux:button size="sm" wire:click="performAction({{ $loop->index }})"
                variant="{{ $loop->first ? 'primary' : 'ghost' }}">
                {{ $action['label'] }}
              </flux:button>
            @endforeach
          </div>
        @endif

      </div>

    </div>
  @endif
</div>