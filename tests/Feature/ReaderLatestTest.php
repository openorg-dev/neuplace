<?php

declare(strict_types=1);

use App\Livewire\Sources\ReaderLatest;
use App\Models\ExtractedEmail;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    DB::statement('PRAGMA ignore_check_constraints = 1;');

    $this->user = User::factory()->create();
    $this->actingAs($this->user);
});

function readerLatestSource(User $user, string $name = 'Acme Digest'): Source
{
    $source = Source::factory()->create(['source_name' => $name]);
    UserSourceSetting::create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => 'active',
    ]);

    return $source;
}

it('lists only the user\'s own updates for that source, at most 10, newest first', function () {
    $source = readerLatestSource($this->user);
    $otherUser = User::factory()->create();
    $otherSource = readerLatestSource($this->user, 'Other Source');

    foreach (range(1, 18) as $i) {
        ExtractedEmail::factory()->create([
            'user_id' => $this->user->id,
            'source_id' => $source->id,
            'subject' => "Issue {$i}",
            'sent_at' => now()->subMinutes(20 - $i),
        ]);
    }

    ExtractedEmail::factory()->create([
        'user_id' => $otherUser->id,
        'source_id' => $source->id,
        'subject' => 'Foreign User Issue',
        'sent_at' => now(),
    ]);

    ExtractedEmail::factory()->create([
        'user_id' => $this->user->id,
        'source_id' => $otherSource->id,
        'subject' => 'Other Source Issue',
        'sent_at' => now(),
    ]);

    $component = Livewire::test(ReaderLatest::class, [
        'sourceId' => $source->id,
    ]);

    $updates = $component->get('updates');
    expect($updates)->toHaveCount(ReaderLatest::LIMIT);
    expect($updates[0]['subject'])->toBe('Issue 18');
    expect($updates[4]['subject'])->toBe('Issue 14');

    $component->assertSee('Latest from Acme Digest')
        ->assertSee('Issue 18')
        ->assertDontSee('Issue 8')
        ->assertDontSee('Foreign User Issue')
        ->assertDontSee('Other Source Issue');
});

it('renders nothing for a source the user cannot view or when there are no other updates', function () {
    $strangerSource = Source::factory()->create(['source_name' => 'Private Source']);
    ExtractedEmail::factory()->create([
        'user_id' => User::factory()->create()->id,
        'source_id' => $strangerSource->id,
        'subject' => 'Hidden Update',
    ]);

    Livewire::test(ReaderLatest::class, ['sourceId' => $strangerSource->id])
        ->assertDontSee('Latest from')
        ->assertDontSee('Hidden Update');

    $this->get(route('viewer.sources.latest', $strangerSource))
        ->assertOk()
        ->assertDontSee('Latest from');

    $ownSource = readerLatestSource($this->user, 'Single Issue Source');
    $onlyUpdate = ExtractedEmail::factory()->create([
        'user_id' => $this->user->id,
        'source_id' => $ownSource->id,
        'subject' => 'Only Issue',
    ]);

    Livewire::test(ReaderLatest::class, [
        'sourceId' => $ownSource->id,
        'currentUpdateId' => $onlyUpdate->id,
    ])
        ->assertDontSee('Latest from')
        ->assertDontSee('Only Issue');
});

it('marks the update read and dispatches ui.stack.push on selectListItem', function () {
    $source = readerLatestSource($this->user);
    $current = ExtractedEmail::factory()->create([
        'user_id' => $this->user->id,
        'source_id' => $source->id,
        'subject' => 'Current Issue',
        'sent_at' => now()->subMinute(),
    ]);
    $target = ExtractedEmail::factory()->create([
        'user_id' => $this->user->id,
        'source_id' => $source->id,
        'subject' => 'Target Issue',
        'read_at' => null,
        'engaged_at' => null,
        'sent_at' => now()->subMinutes(5),
    ]);

    Livewire::test(ReaderLatest::class, [
        'sourceId' => $source->id,
        'currentUpdateId' => $current->id,
    ])
        ->call('selectListItem', $target->id, 'latest')
        ->assertDispatched('ui.stack.push', function (string $event, array $params) use ($source, $target): bool {
            $payload = $params[0] ?? [];

            return ($payload['type'] ?? null) === 'iframe'
                && ($payload['id'] ?? null) === $target->id
                && ($payload['isNavigation'] ?? null) === false
                && ($payload['sourceSlug'] ?? null) === $source->slug;
        });

    $target->refresh();
    expect($target->read_at)->not->toBeNull();
    expect($target->engaged_at)->not->toBeNull();
});

it('does not call markViewed on render', function () {
    $source = readerLatestSource($this->user);
    ExtractedEmail::factory()->count(2)->create([
        'user_id' => $this->user->id,
        'source_id' => $source->id,
    ]);

    Livewire::test(ReaderLatest::class, ['sourceId' => $source->id]);

    $lastViewedAt = UserSourceSetting::where('user_id', $this->user->id)
        ->where('source_id', $source->id)
        ->value('last_viewed_at');

    expect($lastViewedAt)->toBeNull();
});

it('does not respond to viewer-next or viewer-prev events', function () {
    $source = readerLatestSource($this->user);
    $first = ExtractedEmail::factory()->create([
        'user_id' => $this->user->id,
        'source_id' => $source->id,
        'sent_at' => now()->subMinute(),
    ]);
    ExtractedEmail::factory()->create([
        'user_id' => $this->user->id,
        'source_id' => $source->id,
        'sent_at' => now()->subMinutes(2),
    ]);

    $component = Livewire::test(ReaderLatest::class, [
        'sourceId' => $source->id,
        'currentUpdateId' => $first->id,
    ]);

    expect(fn () => $component->dispatch('viewer-next'))
        ->toThrow(\Exception::class, 'Handler for event viewer-next does not exist');

    expect(fn () => $component->dispatch('viewer-prev'))
        ->toThrow(\Exception::class, 'Handler for event viewer-prev does not exist');
});

it('shows More only when the source has more than 10 updates', function () {
    $source = readerLatestSource($this->user, 'Small Source');

    foreach (range(1, 3) as $i) {
        ExtractedEmail::factory()->create([
            'user_id' => $this->user->id,
            'source_id' => $source->id,
            'sent_at' => now()->subMinutes($i),
        ]);
    }

    Livewire::test(ReaderLatest::class, ['sourceId' => $source->id])
        ->assertSet('hasMore', false)
        ->assertSee("That's everything from Small Source.", escape: false);

    foreach (range(4, 16) as $i) {
        ExtractedEmail::factory()->create([
            'user_id' => $this->user->id,
            'source_id' => $source->id,
            'sent_at' => now()->subMinutes($i),
        ]);
    }

    Livewire::test(ReaderLatest::class, ['sourceId' => $source->id])
        ->assertSet('hasMore', true)
        ->assertDontSee("That's everything from", escape: false);
});
