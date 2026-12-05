<?php

namespace App\Livewire\Integrations;

use App\Livewire\BaseComponent;
use App\Models\Integration;
use App\Traits\WithAuthorizationChecks;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Validate;

class GmailCategorySelection extends BaseComponent
{
    use WithAuthorizationChecks;

    #[Validate('boolean')]
    public $promotions = true;

    #[Validate('boolean')]
    public $category_updates = true;

    #[Validate('boolean')]
    public $social = false;

    public bool $isOnboarding = false;

    public function mount(bool $isOnboarding = false, ?Integration $integration = null)
    {
        $this->ensureUserIsAuthenticated();

        $this->isOnboarding = $isOnboarding;

        $integration ??= Integration::where('user_id', Auth::id())
            ->where('provider', 'gmail')
            ->first();

        if ($integration && $integration->settings) {
            $categories = $integration->settings['categories'] ?? [];
            $this->promotions = $categories['promotions'] ?? true;
            $this->category_updates = $categories['updates'] ?? true;
            $this->social = $categories['social'] ?? false;
        }
    }

    public function updated($property)
    {
        if (! $this->isOnboarding && in_array($property, ['promotions', 'category_updates', 'social'])) {
            $this->save($property);
        }
    }

    public function save($changedProperty = null)
    {
        $this->checkRateLimit('settings_update_gmail_categories', 30, 60);

        $this->validate();

        if (! $this->promotions && ! $this->category_updates && ! $this->social) {
            $this->addError('categories', 'You must select at least one category.');

            // Revert state back from database
            $integration = Integration::where('user_id', Auth::id())
                ->where('provider', 'gmail')
                ->first();

            if ($integration && $integration->settings) {
                $categories = $integration->settings['categories'] ?? [];
                $this->promotions = $categories['promotions'] ?? true;
                $this->category_updates = $categories['updates'] ?? true;
                $this->social = $categories['social'] ?? false;
            }

            return;
        }

        $integration = Integration::where('user_id', Auth::id())
            ->where('provider', 'gmail')
            ->first();

        if ($integration) {
            $settings = $integration->settings ?? [];
            $settings['categories'] = [
                'promotions' => (bool) $this->promotions,
                'updates' => (bool) $this->category_updates,
                'social' => (bool) $this->social,
            ];
            $integration->settings = $settings;
            $integration->save();
        }

        if ($this->isOnboarding) {
            \Illuminate\Support\Facades\Log::info('Onboarding save() complete, dispatching event.');
            $this->dispatch('gmail-categories-saved');
        } else {
            \Illuminate\Support\Facades\Log::info('Settings save() complete, dispatching notification.');

            $message = 'Gmail synchronization preferences updated.';
            if ($changedProperty) {
                $name = match ($changedProperty) {
                    'promotions' => 'Promotions',
                    'category_updates' => 'Updates',
                    'social' => 'Social',
                    default => 'Category'
                };
                $state = $this->$changedProperty ? 'enabled' : 'disabled';
                $message = "Gmail '{$name}' synchronization {$state}.";
            }

            // Record notification in DB without showing a toast (the toggle updates immediately).
            $this->dispatchCompleted($message, [], 'integration.update', suppressToast: true);
        }
    }

    public function render()
    {
        return view('livewire.integrations.gmail-category-selection');
    }
}
