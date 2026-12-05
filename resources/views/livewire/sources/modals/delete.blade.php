<div>
    <flux:modal name="confirm-delete-rss-global" class="min-w-[22rem]">
        <div class="space-y-6">
            <div>
                <flux:heading size="lg">Remove RSS Source?</flux:heading>
                <flux:subheading>
                    Are you sure you want to remove <strong>{{ $sourceName }}</strong>? This will delete your subscription and all associated updates.
                </flux:subheading>
            </div>

            <div class="flex gap-2">
                <flux:spacer />

                <flux:modal.close>
                    <flux:button variant="ghost">Cancel</flux:button>
                </flux:modal.close>

                <flux:button variant="danger" 
                    x-on:click="$dispatch('business.list.status.changed', { action: 'items_deleting', ids: [{{ $sourceId }}] }); $wire.delete()"
                    wire:loading.attr="disabled">Confirm Remove</flux:button>
            </div>
        </div>
    </flux:modal>
</div>
