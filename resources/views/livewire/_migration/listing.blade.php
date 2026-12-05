<?php

use App\Services\GoogleService;
use Livewire\Volt\Component;
use Livewire\WithPagination;
use Illuminate\Support\Collection;
use Illuminate\Support\Carbon;

new class extends Component {
    use WithPagination;

    // public Collection $senders = [];

    public Collection $senders;
    public array $selectedSenders = [];

    public ?string $nextPageToken = null;
    public bool $isLoading = false;
    public ?string $error = null;

    public string $selectedMonth;
    public array $loadedMonths = [];

    public function mount(GoogleService $googleService): void
    {
        $this->senders = new Collection();
        $this->selectedMonth = now()->format('Y-m');
        $this->loadedMonths[] = $this->selectedMonth;
        $this->loadSenders($googleService);
    }

    private function loadSenders(GoogleService $googleService): void
    {
        $this->isLoading = true;

        try {
            [$year, $month] = explode('-', $this->selectedMonth);

            $result = $googleService->listPromotionsSenders(client: $googleService->getClient(), year: $year, month: $month);

            $this->senders = $this->senders->merge($result['senders']);
        } catch (\Exception $e) {
            $this->error = __('Failed to load senders.');
        } finally {
            $this->isLoading = false;
        }
    }

    public function changeMonth(GoogleService $googleService, string $month): void
    {
        $this->selectedMonth = $month;
        $this->nextPageToken = null;
        $this->loadSenders($googleService);
    }

    public function loadMore(GoogleService $googleService): void
    {
        $newMonth = Carbon::parse($this->selectedMonth)->subMonth()->format('Y-m');

        if (!in_array($newMonth, $this->loadedMonths)) {
            $this->selectedMonth = $newMonth;
            $this->loadedMonths[] = $newMonth;
            $this->loadSenders($googleService);
        }
    }

    public function toggleSender(string $email): void
    {
        if (in_array($email, $this->selectedSenders)) {
            $this->selectedSenders = array_diff($this->selectedSenders, [$email]);
        } else {
            $this->selectedSenders[] = $email;
        }
    }
}; ?>

<div>
  <flux:heading size="lg" class="mb-4">Promotion Senders</flux:heading>

  <div class="space-y-6">
    @foreach ($loadedMonths as $month)
      <div class="border-b dark:border-gray-700 pb-4">
        <h2 class="text-lg font-semibold text-gray-800 dark:text-gray-200 mb-4">
          {{ Date::parse($month)->translatedFormat('F Y') }}
        </h2>

        <div class="grid gap-3">
          @foreach ($senders->where('month', $month) as $sender)
            <flux-card class="p-3 hover:bg-gray-50 dark:hover:bg-gray-800/50 transition-colors relative" :class="{ 'ring-2 ring-primary-500': {{ in_array($sender['email'], $selectedSenders) ? 'true' : 'false' }} }">
                <div class="flex items-center gap-3">
                  <!-- Checkbox -->
                  <div class="flex items-center h-5">
                    <input type="checkbox" wire:model="selectedSenders" value="{{ $sender['email'] }}"
                      class="h-4 w-4 text-primary-600 border-gray-300 rounded focus:ring-primary-500 dark:bg-gray-800 dark:border-gray-600">
                  </div>

                  <flux-avatar label="{{ $sender['name'] ?? $sender['email'] }}" size="md" class="shrink-0" />

                  <div class="min-w-0">
                    <p class="truncate font-medium text-gray-900 dark:text-white">
                      {{ $sender['name'] ?? __('No name') }}
                    </p>
                    <p class="truncate text-sm text-gray-600 dark:text-gray-300">
                      {{ $sender['email'] }}
                    </p>
                  </div>
                </div>
            </flux-card>
          @endforeach
        </div>
      </div>
    @endforeach
  </div>

  @if ($isLoading)
    <div class="flex justify-center py-6">
  
    </div>
  @endif

  @if ($error)
    <flux-callout type="error" class="mt-4">
      {{ $error }}
    </flux-callout>
  @endif

  <!-- Load More Butonu -->
  @if (count($loadedMonths) < 12)
    <div class="mt-8 flex justify-center">
      <flux:button wire:click="loadMore" wire:loading.attr="disabled" variant="outline" icon-leading="arrow-down"
        class="w-full sm:w-auto">
        <span wire:loading wire:target="loadMore">
          ... Loading
        
        </span>
        {{ __('Load Previous Month') }}
      </flux:button>
    </div>
  @endif

  <!-- Load More Button -->

  {{-- <div class="mt-6 flex justify-center">

    <flux:button wire:click="loadMore" wire:loading.attr="disabled" icon-leading="arrow-down">
      {{ __('Load More') }}
    </flux:button>

  </div> --}}


  {{-- @php
    function getMonthOptions(): array
    {
        $months = [];
        $current = now()->startOfMonth();

        for ($i = 0; $i < 12; $i++) {
            $value = $current->format('Y-m');
            $label = $current->translatedFormat('F Y');
            $months[$value] = $label;
            $current->subMonth();
        }

        return $months;
    }
  @endphp --}}

</div>
