<?php

use App\Jobs\CleanExistingSubjectsJob;
use App\Livewire\Settings\UpdatesSettings;
use App\Models\ExtractedEmail;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create(['preferences' => ['clean_subjects' => false]]);
    $this->actingAs($this->user);
    Bus::fake([CleanExistingSubjectsJob::class]);
});

it('asks before turning clean subjects on and saves nothing yet', function () {
    Livewire::test(UpdatesSettings::class)
        ->set('clean_subjects', true)
        ->assertSet('showCleanSubjectsModal', true)
        ->assertSet('clean_subjects', false);

    expect($this->user->fresh()->preferences['clean_subjects'])->toBeFalse();
    Bus::assertNotDispatched(CleanExistingSubjectsJob::class);
});

it('enables the setting, queues the cleanup and shows a started toast on confirm', function () {
    Livewire::test(UpdatesSettings::class)
        ->set('clean_subjects', true)
        ->call('confirmCleanSubjects')
        ->assertSet('showCleanSubjectsModal', false)
        ->assertSet('clean_subjects', true);

    expect($this->user->fresh()->preferences['clean_subjects'])->toBeTrue();
    Bus::assertDispatched(CleanExistingSubjectsJob::class, fn ($job) => $job->userId === $this->user->id);
    expect(UserNotification::where('user_id', $this->user->id)->where('dedup_key', "update.clean_subjects.{$this->user->id}")->exists())->toBeTrue();
});

it('leaves the setting off when the modal is cancelled', function () {
    Livewire::test(UpdatesSettings::class)
        ->set('clean_subjects', true)
        ->call('cancelCleanSubjects')
        ->assertSet('showCleanSubjectsModal', false)
        ->assertSet('clean_subjects', false);

    expect($this->user->fresh()->preferences['clean_subjects'])->toBeFalse();
    Bus::assertNotDispatched(CleanExistingSubjectsJob::class);
});

it('turns the setting off without asking', function () {
    $this->user->update(['preferences' => ['clean_subjects' => true]]);

    Livewire::test(UpdatesSettings::class)
        ->set('clean_subjects', false)
        ->assertSet('showCleanSubjectsModal', false);

    expect($this->user->fresh()->preferences['clean_subjects'])->toBeFalse();
});

it('cleans existing subjects and completes the toast lifecycle', function () {
    $this->user->update(['preferences' => ['clean_subjects' => true]]);
    $email = ExtractedEmail::factory()->create(['user_id' => $this->user->id, 'subject' => '🌦️ Tera Holding\'e operasyon']);

    app()->call([new CleanExistingSubjectsJob($this->user->id), 'handle']);

    expect($email->fresh()->subject)->toBe("Tera Holding'e operasyon");

    $notification = UserNotification::where('user_id', $this->user->id)
        ->where('dedup_key', "update.clean_subjects.{$this->user->id}")
        ->first();
    expect($notification->type)->toBe('update.clean_subjects.completed')
        ->and($notification->display_mode)->toBe('toast');
});

it('does nothing if the setting was turned off before the job ran', function () {
    $email = ExtractedEmail::factory()->create(['user_id' => $this->user->id, 'subject' => '🌦️ Tera Holding\'e operasyon']);

    app()->call([new CleanExistingSubjectsJob($this->user->id), 'handle']);

    expect($email->fresh()->subject)->toBe("🌦️ Tera Holding'e operasyon");
});
