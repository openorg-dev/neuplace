<?php

use App\Livewire\Actions\Logout;
use App\Services\AccountDeletionService;
use Illuminate\Support\Facades\Auth;
use Livewire\Volt\Component;

new class extends Component {
  public string $confirmation = '';
  public bool $reauthRequired = false;

  /**
   * Delete the currently authenticated user.
   */
  public function deleteUser(Logout $logout): void
  {
    $this->validate([
      'confirmation' => ['required', 'in:DELETE,delete'],
    ], [
      'confirmation.in' => __('Please type DELETE to confirm.')
    ]);

    $loggedInAt = session('auth.logged_in_at');
    if (! $loggedInAt || (now()->timestamp - $loggedInAt) > 600) {
      $targetUrl = url()->previous();
      if (! $targetUrl || str_contains($targetUrl, '/livewire/')) {
        $targetUrl = route('settings.index', ['page' => 'profile']);
      }
      session()->put('url.intended', $targetUrl);
      $this->reauthRequired = true;
      $this->addError('confirmation', __('For security, please sign in with Google again to confirm account deletion.'));
      return;
    }

    $user = Auth::user();

    // Log out before deleting: calling logout on a deleted model re-creates the row via remember_token.
    $logout();

    app(AccountDeletionService::class)->delete($user);

    $this->js("window.top.location.href = '/'");
  }
}; ?>

<section class="w-full">
  <x-ui.settings.card type="danger">
    <x-ui.settings.row type="danger" title="{{ __('Delete account') }}" description="{{ __('Permanently delete your account and all of its resources.') }}">
      <x-slot:action>
        <flux:modal.trigger name="confirm-user-deletion">
          <flux:button size="sm"  variant="danger" x-data="" x-on:click.prevent="$dispatch('open-modal', 'confirm-user-deletion')">
            {{ __('Delete account') }}
          </flux:button>
        </flux:modal.trigger>
      </x-slot:action>
    </x-ui.settings.row>
  </x-ui.settings.card>


  <flux:modal name="confirm-user-deletion" :show="$errors->isNotEmpty()" focusable class="w-[calc(100vw-2rem)] max-w-lg">
    <form method="post" wire:submit="deleteUser" class="space-y-6">
      @csrf
      <div>
        <flux:heading size="lg">{{ __('Are you sure you want to delete your account?') }}</flux:heading>

        <flux:subheading>
          {{ __('Once your account is deleted, all of its resources and data will be permanently deleted. Please type DELETE to confirm.') }}
        </flux:subheading>
      </div>

      <flux:input wire:model="confirmation" :label="__('Type DELETE to confirm')" />
      @if ($reauthRequired)
        <div class="mt-2 text-sm text-red-400">
          <a href="{{ route('google.reauth') }}" class="underline font-medium hover:text-red-500">
            {{ __('Sign in with Google') }} &rarr;
          </a>
        </div>
      @endif

      <div class="flex justify-end space-x-2 rtl:space-x-reverse">
        <flux:modal.close>
          <flux:button variant="filled">{{ __('Cancel') }}</flux:button>
        </flux:modal.close>

        <flux:button variant="danger" type="submit">{{ __('Delete account') }}</flux:button>
      </div>
    </form>
  </flux:modal>
</section>