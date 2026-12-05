<flux:modal name="add-rss-source" class="md:w-96">
    <form method="post" wire:submit.prevent="addRssSource" class="space-y-6">
      @csrf
        <div>
            <flux:heading size="lg">Add RSS Feed</flux:heading>
            <flux:subheading>Enter the URL of the RSS feed you want to follow.</flux:subheading>
        </div>

        <div class="space-y-4">
            <flux:input label="Feed URL" wire:model="newRssUrl" placeholder="https://example.com/feed.xml" required />
            <flux:input label="Source Name (Optional)" wire:model="newRssName" placeholder="e.g. My Favorite Blog" />
        </div>

        <div class="flex gap-2 justify-end">
            <flux:modal.close>
                <flux:button variant="ghost">Cancel</flux:button>
            </flux:modal.close>
            <flux:button type="submit" variant="filled" wire:loading.attr="disabled">
                <span wire:loading.remove wire:target="addRssSource">Add Feed</span>
                <span wire:loading wire:target="addRssSource">Adding...</span>
            </flux:button>
        </div>
    </form>
</flux:modal>
