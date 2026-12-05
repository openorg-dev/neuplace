<?php

use Livewire\Volt\Component;
use Livewire\Attributes\Url;
use App\Models\GoogleToken;
use App\Services\YouTubeService;

new class extends Component {
  #[Url]
  public bool $test = false;

  public array $selectedChannels = [];
  public array $channels = [];
  public bool $isConnected = false;
  public bool $selectAll = true;
  public int $importedCount = 0;
  public bool $isFetching = false;
  public string $errorMessage = '';
  public bool $isSubscriptionPrivate = false;

  public function mount(): void
  {
    $token = GoogleToken::where('user_id', auth()->id())->first();
    $this->isConnected = $token && $token->hasScope('https://www.googleapis.com/auth/youtube.readonly');

    if ($this->isConnected && empty($this->channels)) {
      $this->fetchChannels();
    }
  }

  public function fetchChannels(): void
  {
    $this->isFetching = true;
    $this->errorMessage = '';
    $this->isSubscriptionPrivate = false;

    try {
      $service = app(YouTubeService::class);
      $fetched = $service->fetchSubscriptions(auth()->id());

      $this->channels = $fetched->map(fn($ch) => [
        'channel_id' => $ch['channel_id'],
        'title' => $ch['title'],
        'description' => $ch['description'] ?? '',
        'thumbnail_url' => $ch['thumbnail_url'] ?? null,
      ])->sortBy('title')->values()->toArray();

      $this->selectedChannels = array_column($this->channels, 'channel_id');
    } catch (\Exception $e) {
      \Illuminate\Support\Facades\Log::error('YouTube fetch failed: ' . $e->getMessage());
      if (str_contains($e->getMessage(), 'subscriptionForbidden')) {
        $this->isSubscriptionPrivate = true;
        $this->errorMessage = 'Your YouTube subscriptions are private.';
      } else {
        $this->errorMessage = 'Failed to fetch subscriptions. Please try again.';
      }
    }

    $this->isFetching = false;
  }

  public function updatedSelectAll(bool $value): void
  {
    if ($value) {
      $this->selectedChannels = array_column($this->channels, 'channel_id');
    } else {
      $this->selectedChannels = [];
    }
  }

  public function importSelected(): void
  {
    if (empty($this->selectedChannels)) {
      $this->skip();
      return;
    }

    $selectedData = array_filter($this->channels, fn($ch) =>
      in_array($ch['channel_id'], $this->selectedChannels)
    );

    $service = app(YouTubeService::class);
    $this->importedCount = $service->importChannelsAsSources(
      auth()->id(),
      $selectedData
    );

    app(\App\Services\NotificationService::class)->notify(
      userId: auth()->id(),
      type: 'integration.youtube.import',
      message: "{$this->importedCount} YouTube channels imported",
      dedupKey: 'youtube.import.' . auth()->id(),
      displayMode: 'notice',
      isDismissible: true
    );

    $this->redirectRoute('updates.index', navigate: true);
  }

  public function skip(): void
  {
    $message = empty($this->channels) 
        ? '0 channels imported. No subscriptions were found in your account.'
        : '0 channels imported. You can always import them later.';

    app(\App\Services\NotificationService::class)->notify(
        userId: auth()->id(),
        type: 'integration.youtube.skipped',
        message: 'YouTube Connected',
        meta: ['description' => $message],
        dedupKey: 'youtube.import.skipped.' . auth()->id(),
        displayMode: 'notice',
        isDismissible: true
    );

    $this->redirectRoute('updates.index', navigate: true);
  }
}; ?>

<div class="space-y-6">

  {{-- Phase 1: Connect --}}
  @if(!$isConnected && empty($channels))
    <div class="space-y-6">
      <div>
        <flux:heading size="lg">YouTube Subscriptions</flux:heading>
        <flux:description>Import your YouTube subscriptions as sources to stay updated on new videos.</flux:description>
      </div>

      <div class="pt-2">
        @if($test)
          <flux:button wire:click="fetchChannels" variant="primary" color="teal" class="w-full">
            <x-phosphor-youtube-logo-fill class="size-5 mr-2" />
            Connect YouTube (Test)
          </flux:button>
        @else
          <flux:button
            variant="primary"
            color="teal"
            href="{{ route('google.connect', ['scope' => 'youtube', 'redirect_to' => route('integration.youtube')]) }}"
            class="w-full"
          >
            <x-phosphor-youtube-logo-fill class="size-5 mr-2" />
            {{ __('Connect YouTube') }}
          </flux:button>
        @endif
      </div>

      <div class="flex justify-end">
        <flux:button wire:click="skip" variant="ghost" size="sm" class="opacity-50">
          {{ __('Skip for now') }}
        </flux:button>
      </div>
    </div>
  @endif

  {{-- Phase 1.5: Fetching --}}
  @if($isFetching)
    <div class="space-y-6">
      <div>
        <flux:heading size="lg">Fetching Subscriptions</flux:heading>
        <flux:description>We're pulling your YouTube subscriptions. This usually takes a few seconds.</flux:description>
      </div>

      <div class="flex justify-center py-8">
        <div class="flex items-center gap-3">
          <x-phosphor-circle-notch-bold class="text-teal-500 size-5 animate-spin" />
          <flux:text variant="subtle">Fetching channels<span class="dots"></span></flux:text>
        </div>
      </div>
    </div>
  @endif

  {{-- Error state --}}
  @if($errorMessage)
    <div class="space-y-6">
      <div>
        <flux:heading size="lg" class="text-red-500">Import Failed</flux:heading>
        @if($isSubscriptionPrivate)
          <flux:description>
            Your YouTube subscriptions are set to private. To import them, you need to make them public first:
            <br><br>
            1. Go to <a href="https://www.youtube.com/account_privacy" target="_blank" class="text-teal-500 hover:underline">YouTube Privacy Settings</a><br>
            2. Turn off <strong>"Keep all my subscriptions private"</strong><br>
            3. Come back here and try again.
          </flux:description>
        @else
          <flux:description>{{ $errorMessage }}</flux:description>
        @endif
      </div>

      <div class="flex gap-3">
        <flux:button
          wire:click="fetchChannels"
          variant="primary"
          color="teal"
          class="flex-1"
        >
          {{ __('Try Again') }}
        </flux:button>
        <flux:button wire:click="skip" variant="ghost" class="flex-1">
          {{ __('Skip') }}
        </flux:button>
      </div>
    </div>
  @endif

  {{-- Phase 2: Channel Picker --}}
  @if(!$isFetching && !$errorMessage && count($channels) > 0)
    <div class="space-y-5">
      <div>
        <flux:heading size="lg">Select Channels</flux:heading>
        <flux:description>Choose which YouTube channels you'd like to follow. Their new videos will appear in your feed.</flux:description>
      </div>

      {{-- Select All --}}
      <div class="flex items-center justify-between px-1">
        <label class="flex items-center gap-2 cursor-pointer">
          <flux:checkbox wire:model.live="selectAll" />
          <flux:text size="sm" class="font-medium">Select All ({{ count($channels) }})</flux:text>
        </label>
        <flux:text size="xs" variant="subtle">{{ count($selectedChannels) }} selected</flux:text>
      </div>

      {{-- Channel List --}}
      <div class="max-h-[280px] overflow-y-auto space-y-1 rounded-lg border border-zinc-200 dark:border-zinc-700/50 p-2 scrollbar-thin">
        @foreach($channels as $channel)
          <label
            class="flex items-center gap-3 p-2.5 rounded-lg cursor-pointer transition-colors hover:bg-zinc-50 dark:hover:bg-zinc-800/50
              {{ in_array($channel['channel_id'], $selectedChannels) ? 'bg-teal-50/50 dark:bg-teal-900/10' : '' }}"
          >
            <flux:checkbox
              wire:model.live="selectedChannels"
              value="{{ $channel['channel_id'] }}"
            />

            @if($channel['thumbnail_url'] ?? null)
              <img
                src="{{ $channel['thumbnail_url'] }}"
                alt="{{ $channel['title'] }}"
                class="size-8 rounded-full object-cover ring-1 ring-zinc-200 dark:ring-zinc-700 flex-shrink-0"
                loading="lazy"
              />
            @else
              <div class="size-8 rounded-full bg-teal-100 dark:bg-teal-900/30 flex items-center justify-center flex-shrink-0">
                <x-phosphor-youtube-logo-fill class="size-4 text-teal-500" />
              </div>
            @endif

            <flux:text size="sm" class="truncate font-medium">{{ $channel['title'] }}</flux:text>
          </label>
        @endforeach
      </div>

      {{-- Import Button --}}
      <div class="pt-2 space-y-3">
        <flux:button
          wire:click="importSelected"
          variant="primary"
          color="teal"
          class="w-full"
          wire:loading.attr="disabled"
        >
          <span wire:loading.remove wire:target="importSelected">
            {{ __('Import Selected') }} ({{ count($selectedChannels) }})
          </span>
          <span wire:loading wire:target="importSelected">
            <x-phosphor-circle-notch-bold class="size-4 mr-2 animate-spin" /> {{ __('Importing...') }}
          </span>
        </flux:button>

        <div class="flex justify-end">
          <flux:button wire:click="skip" variant="ghost" size="sm" class="opacity-50">
            {{ __('Skip for now') }}
          </flux:button>
        </div>
      </div>

    </div>
  @endif

  {{-- Phase 3: No channels found --}}
  @if(empty($channels) && $isConnected && !$isFetching && empty($errorMessage))
    <div class="space-y-6">
      <div class="py-8 flex items-center gap-2 justify-center text-center border border-dashed border-amber-500/30 bg-amber-500/5 rounded-xl">
        <x-phosphor-warning-fill class="size-4 text-amber-500" />
        <flux:text class="text-amber-500 font-medium">No subscriptions found in your YouTube account.</flux:text>
      </div>
      <flux:button wire:click="skip" variant="ghost" class="w-full">
        {{ __('Go to Dashboard') }}
      </flux:button>
    </div>
  @endif
</div>
