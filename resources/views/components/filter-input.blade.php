{{-- resources/views/components/search-input.blade.php --}}
@props([
    'model' => 'search',
    'placeholder' => 'Search...',
    'errors' => [],
    'kbd' => '⌘K',
    'debounce' => 300,
])

<div 
  x-data="{ focusSearch() { $refs.searchInput.focus(); } }"
  x-on:keydown.window.cmd.k.prevent="focusSearch()"
  x-on:keydown.window.ctrl.k.prevent="focusSearch()"
  class="relative">

  <flux:input 
  x-ref="searchInput"
  :invalid="!empty($errors)"
  kbd="{{ $kbd }}" 
  placeholder="{{ $placeholder }}" 
  wire:model.live.debounce.300ms="search"
  clearable
  
  />

  <!-- Validation Error Display -->
  @if (!empty($errors))
    <div class="absolute top-full left-0 mt-2 w-full">
      <div class="">
        @foreach ($errors as $error)
          @if (is_array($error))
            @foreach ($error as $message)
              <flux:text color="red" class="text-xs block">{{ $message }}</flux:text>
            @endforeach
          @else
            <flux:text color="red" class="text-xs block">{{ $error }}</flux:text>
          @endif
        @endforeach
      </div>
    </div>
  @endif
</div>
