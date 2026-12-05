<div class="w-full">
        {{-- Hidden when empty; both asides report their state under their own key. --}}
        @php($asideKey = $this->sourceType === 'watchlist' ? 'watchlist' : 'favorites')
        <div class="hidden" wire:key="{{ $keyPrefix }}{{ $asideKey }}-state-{{ count($sources) > 0 ? 'full' : 'empty' }}"
          x-init="$dispatch('aside-widget-has-items', { key: '{{ $asideKey }}', hasItems: {{ count($sources) > 0 ? 'true' : 'false' }} })"></div>

        {{-- Actual Content with Fade-in Effect --}}
        {{-- Entry animation lives on x-ui.aside; avoid a second fade here. --}}
        <div>
            
            {{-- Render nothing (not even the heading) when empty so we do not show a blank list. --}}
            @if (count($sources) > 0)
                @include('livewire.sources._favorite-list', [
                    'sources' => $sources,
                    'storeName' => $this->sourceType,
                    'context' => $this->sourceType,
                    'keyPrefix' => $keyPrefix,
                ])
            @elseif ($sidebarIsEmpty)
                {{-- Show muted skeleton only when both Favorites and Recent are empty for new users. --}}
                <div class="w-full flex flex-col opacity-60">
                    <x-ui.skeleton.sidebar count="4" />

                    <div class="mt-4 px-2">
                        <flux:text variant="subtle" class="font-mono text-xs">
                            {{ __('Sources you read and favorite will gather here.') }}
                        </flux:text>
                    </div>
                </div>
            @endif
        </div>
</div>
