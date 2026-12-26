@php
  $health = app(\App\Services\Ai\AiConnectionHealth::class);
  $status = $health->status();
@endphp

@if ($status !== \App\Enums\AiConnectionStatus::Healthy)
  <p class="px-4 md:px-5 pb-4 text-xs text-zinc-500">
    @can('ce-admin')
      @if ($status === \App\Enums\AiConnectionStatus::NotConfigured)
        Set up AI in
        <flux:link
          href="{{ route('settings.index', ['page' => 'ai']) }}"
          x-on:click.prevent="window.dispatchEvent(new CustomEvent('settings-select', { detail: 'ai' }))"
        >Settings &gt; AI</flux:link>.
      @elseif ($status === \App\Enums\AiConnectionStatus::Untested)
        Test your AI connection in
        <flux:link
          href="{{ route('settings.index', ['page' => 'ai']) }}"
          x-on:click.prevent="window.dispatchEvent(new CustomEvent('settings-select', { detail: 'ai' }))"
        >Settings &gt; AI</flux:link> first.
      @else
        @php
          $problem = $health->problem() ?? \App\Enums\AiConnectionProblem::Unknown;
        @endphp
        AI is not working: {{ $problem->message($health->activeProvider()) }} Check
        <flux:link
          href="{{ route('settings.index', ['page' => 'ai']) }}"
          x-on:click.prevent="window.dispatchEvent(new CustomEvent('settings-select', { detail: 'ai' }))"
        >Settings &gt; AI</flux:link>.
      @endif
    @else
      AI is not available right now.
    @endcan
  </p>
@endif
