<div>
    <flux:modal wire:model="showFirstTimeModal" class="max-w-md">
        <div class="space-y-6">
            <div>
                <flux:heading size="lg">Disabling Sources</flux:heading>
                <flux:description>
                    You are about to disable a source. 
                </flux:description>
            </div>
            
            <div class="p-4 bg-zinc-50 dark:bg-zinc-800/50 rounded-xl space-y-2 border border-zinc-200 dark:border-zinc-700/50">
                <div class="flex gap-3">
                    <x-phosphor-eye-slash class="size-6 text-zinc-500 flex-shrink-0" />
                    <div>
                        <p class="font-medium text-sm text-zinc-900 dark:text-zinc-100">No new updates will be fetched</p>
                        <p class="text-sm text-zinc-500">We will completely stop fetching new content from this source.</p>
                    </div>
                </div>
                <div class="flex gap-3">
                    <x-phosphor-clock-counter-clockwise class="size-6 text-zinc-500 flex-shrink-0" />
                    <div>
                        <p class="font-medium text-sm text-zinc-900 dark:text-zinc-100">Historical data is kept</p>
                        <p class="text-sm text-zinc-500">Previously fetched updates will remain until they expire according to your retention settings.</p>
                    </div>
                </div>
            </div>

            <div class="flex justify-end gap-2">
                <flux:button wire:click="cancelDisable" variant="ghost">Cancel</flux:button>
                <flux:button wire:click="confirmDisable" variant="primary">Got it, Disable Source</flux:button>
            </div>
        </div>
    </flux:modal>
</div>
