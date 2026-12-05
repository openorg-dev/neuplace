<x-layouts.viewer>
    <div class="flex items-center justify-center h-full min-h-[400px]">
        <x-ui.empty-state :title="$title">
            <flux:text variant="subtle" class="text-center max-w-sm mx-auto">
                {{ $message }}
            </flux:text>
            
            <div class="mt-8 flex justify-center">
                <flux:button href="{{ route('updates.index') }}" variant="filled">
                    Back to Feed
                </flux:button>
            </div>
        </x-ui.empty-state>
    </div>
</x-layouts.viewer>
