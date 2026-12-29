<?php

declare(strict_types=1);

use App\Domain\Updates\DTO\UpdateDTO;
use App\Livewire\UserUpdates;
use App\Models\ExtractedEmail;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

uses(RefreshDatabase::class);

// Every list render makes the browser parse the whole list again, and a Flux tooltip in
// that parsed copy keeps it in memory for the life of the tab. A sync with nothing new
// must not render, and list rows carry no Flux tooltip.

beforeEach(function () {
    DB::statement('PRAGMA ignore_check_constraints = 1;');

    $this->user = User::factory()->create();
    $this->actingAs($this->user);

    $this->source = Source::factory()->create();
    UserSourceSetting::create([
        'user_id' => $this->user->id,
        'source_id' => $this->source->id,
        'status' => 'active',
    ]);
    ExtractedEmail::factory()->create([
        'user_id' => $this->user->id,
        'source_id' => $this->source->id,
        'subject' => 'Already here',
        'sent_at' => now()->subHour(),
    ]);
});

it('does not render the list for a sync with nothing new, and renders again once something arrives', function () {
    $component = Livewire::test(UserUpdates::class)->call('loadFeeds');

    // Nothing new: no render, several times in a row.
    foreach (range(1, 3) as $_) {
        $component->call('onSyncCompleted', $this->user->id, ['new_updates' => 0], []);
        expect($component->effects)->not->toHaveKey('html');
    }

    // Another user's sync: no render either.
    $component->call('onSyncCompleted', $this->user->id + 999, ['new_updates' => 3], [$this->source->id]);
    expect($component->effects)->not->toHaveKey('html');

    // Something new: the list renders and shows it.
    ExtractedEmail::factory()->create([
        'user_id' => $this->user->id,
        'source_id' => $this->source->id,
        'subject' => 'Fresh arrival',
        'sent_at' => now(),
    ]);
    $component->call('onSyncCompleted', $this->user->id, ['new_updates' => 1], [$this->source->id]);
    expect($component->effects)->toHaveKey('html');
    $component->assertSee('Fresh arrival');

    // And back to quiet: no render.
    $component->call('onSyncCompleted', $this->user->id, ['new_updates' => 0], []);
    expect($component->effects)->not->toHaveKey('html');
});

it('renders list rows without a Flux tooltip but keeps the Save and Watch labels', function () {
    $email = ExtractedEmail::factory()->create([
        'user_id' => $this->user->id,
        'source_id' => $this->source->id,
        'subject' => 'Video row',
        'original_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
    ]);
    $email->setRelation('source', $this->source);
    $dto = UpdateDTO::fromModel($email)->toArray();

    $this->blade('@include("livewire.updates.list.item", ["update" => $update, "timestampField" => "sent_at"])', ['update' => $dto])
        ->assertDontSee('ui-tooltip', escape: false)
        ->assertDontSee('data-flux-tooltip', escape: false)
        ->assertSee('aria-label="Watch"', escape: false)
        ->assertSee('title="Watch"', escape: false);

    $this->blade('<x-updates.save-toggle id="1" />')
        ->assertDontSee('ui-tooltip', escape: false)
        ->assertDontSee('data-flux-tooltip', escape: false)
        ->assertSee('aria-label="Save"', escape: false)
        ->assertSee('title="Save"', escape: false);
});
