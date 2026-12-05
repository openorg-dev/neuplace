<?php

namespace App\Livewire;

use App\Models\Reminder;
use App\Services\ReminderService;
use App\Traits\DispatchableNotifications;
use App\Traits\WithAuthorizationChecks;

class ReminderToggle extends BaseComponent
{
    use DispatchableNotifications, WithAuthorizationChecks;

    protected $reminderService;

    public int $emailId;

    public bool $isReminderSet = false;

    public string $variant = 'filled';

    public string $size = 'md';

    protected $listeners = ['remindersUpdated' => 'hydrateReminderState'];

    public function hydrateReminderState($activeReminders)
    {
        if (is_array($activeReminders)) {
            $this->isReminderSet = in_array($this->emailId, $activeReminders);
        }
    }

    public function getIsReminderSetProperty()
    {
        return in_array($this->emailId, $this->getParentActiveReminders());
    }

    private function getParentActiveReminders()
    {
        return app('active-reminders-cache') ?: [];
    }

    public function boot(): void
    {
        $this->reminderService = app(ReminderService::class);
    }

    public function mount($emailId, $variant = 'filled', $size = 'md')
    {
        $this->emailId = (int) $emailId;
        $this->variant = $variant;
        $this->size = $size;
        // $this->syncReminderState();
    }

    protected function syncReminderState(): void
    {
        $this->isReminderSet = Reminder::where('user_id', Auth()->id())
            ->where('email_id', $this->emailId)
            ->where('remind_until', '>', now())
            ->exists();
    }

    protected function getCurrentReminder()
    {
        return Reminder::where('user_id', Auth()->id())
            ->where('email_id', $this->emailId)
            ->first();
    }

    public function toggle()
    {

        if (\Illuminate\Support\Facades\RateLimiter::tooManyAttempts('reminder-toggle:'.auth()->id(), 10)) {
            $this->notifyUser(
                type: 'system.rate_limited',
                message: 'Too many attempts. Please try again later.',
                displayMode: 'toast'
            );

            return;
        }

        \Illuminate\Support\Facades\RateLimiter::hit('reminder-toggle:'.auth()->id());

        $userId = auth()->id();

        if (! \Illuminate\Support\Facades\Gate::allows('create', Reminder::class)) {
            $this->notifyUser(
                type: 'system.policy_violation',
                message: 'You are not authorized to manage reminders',
                displayMode: 'toast'
            );

            return;
        }

        $this->syncReminderState();

        if ($this->isReminderSet) {
            $this->removeReminder($userId);
        } else {
            $this->addReminder($userId);
        }

        $this->dispatch('reminders-updated');
    }

    protected function removeReminder(int $userId): void
    {
        $existing = $this->getCurrentReminder();

        if (! $existing) {
            $this->notifyUser(
                type: 'system.error',
                message: 'Reminder not found',
                displayMode: 'toast'
            );

            return;
        }

        if (! \Illuminate\Support\Facades\Gate::allows('delete', $existing)) {
            $this->notifyUser(
                type: 'system.policy_violation',
                message: 'You are not authorized to delete this reminder',
                displayMode: 'toast'
            );

            return;
        }

        $deleted = $this->reminderService->deleteReminder($userId, $existing->id);

        if ($deleted) {
            $this->isReminderSet = false;
            $this->dispatch('business.update.items.removed', ids: [$this->emailId]);
            $this->notifyUser(
                type: 'update.save.completed',
                message: 'Removed from saves',
                displayMode: 'toast',
                dedupKey: "reminder.removed.{$userId}.{$this->emailId}",
                suppressToast: true
            );
            $this->dispatchItemsRemoved([$this->emailId]);
        } else {
            $this->notifyUser(
                type: 'update.save.failed',
                message: 'Failed to remove from saves',
                displayMode: 'toast'
            );
        }
    }

    protected function addReminder(int $userId): void
    {
        if (! \Illuminate\Support\Facades\Gate::allows('create', Reminder::class)) {
            $this->notifyUser(
                type: 'system.policy_violation',
                message: 'You are not authorized to create reminders',
                displayMode: 'toast'
            );

            return;
        }

        $emailExists = \App\Models\ExtractedEmail::where('id', $this->emailId)->exists();
        if (! $emailExists) {
            $this->notifyUser(
                type: 'system.error',
                message: 'Email not found',
                displayMode: 'toast'
            );

            return;
        }

        $created = $this->reminderService->createReminder($userId, $this->emailId, now()->addDays(7));

        if ($created) {
            $this->isReminderSet = true;
            $this->notifyUser(
                type: 'update.save.completed',
                message: 'Added to saves',
                displayMode: 'toast',
                dedupKey: "reminder.added.{$userId}.{$this->emailId}",
                suppressToast: true
            );
        } else {
            $this->notifyUser(
                type: 'update.save.failed',
                message: 'Failed to add to saves',
                displayMode: 'toast'
            );
        }
    }

    public function render()
    {
        return view('livewire.reminder-toggle');
    }
}
