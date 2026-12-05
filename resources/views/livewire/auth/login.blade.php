<?php

use App\Models\User;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('components.layouts.auth')] class extends Component
{
    public function with(): array
    {
        $hasUsers = User::query()->exists();
        $hasAllowedEmails = ! empty(config('neuplace.ce.allowed_emails', []));
        $setupIncomplete = ! $hasUsers && ! $hasAllowedEmails;

        [$title, $description] = match (true) {
            $hasUsers => [__('Welcome back'), __('')],
            $hasAllowedEmails => [
                __('Welcome to Neuplace'),
                __('Your self-hosted instance is ready. Sign in with Google to get started.'),
            ],
            default => [
                __('Setup incomplete'),
                __('No allowed email addresses are configured yet.'),
            ],
        };

        return [
            'title' => $title,
            'description' => $description,
            'setupIncomplete' => $setupIncomplete,
        ];
    }
}; ?>

<div class="flex flex-col gap-6">
  <x-auth.header :title="$title" :description="$description" />

  <!-- Session Status -->
  <x-auth.session-status class="text-center" :status="session('status')" />

  @if ($errors->has('email'))
    <div class="rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-400 text-center">
      {{ $errors->first('email') }}
    </div>
  @endif

  @if ($setupIncomplete)
    <div class="flex flex-col gap-2 text-center">
      <flux:text>
        {{ __('Add CE_ALLOWED_EMAILS to your .env file (the first address becomes the owner), then restart the container.') }}
      </flux:text>
      <flux:text variant="strong" class="font-mono">
        CE_ALLOWED_EMAILS=you@example.com
      </flux:text>
    </div>
  @endif

  <div class="flex justify-center">
    @if ($setupIncomplete)
      <flux:button variant="outline" disabled>
        <x-phosphor-google-logo class="size-5 mr-2" />
        {{ __('Continue with Google') }}
      </flux:button>
    @else
      <flux:button variant="outline" href="{{ route('google.login') }}">
        <x-phosphor-google-logo class="size-5 mr-2" />
        {{ __('Continue with Google') }}
      </flux:button>
    @endif
  </div>
</div>