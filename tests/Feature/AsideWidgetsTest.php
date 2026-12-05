<?php

declare(strict_types=1);

use App\Livewire\Aside\Home;
use App\Livewire\Settings\AsideSettings;
use App\Livewire\Topics\Custom;
use App\Models\ExtractedEmail;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use App\Services\AsidePreferenceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    DB::statement('PRAGMA ignore_check_constraints = 1;');

    $this->user = User::factory()->create([
        'preferences' => [
            'auto_tagging' => true,
            'appearance' => ['show_background' => false],
        ],
    ]);
    $this->actingAs($this->user);
});

function asideSource(User $user, ?string $topic, ?string $purpose = null, string $status = 'active'): Source
{
    $source = Source::factory()->create([
        'topic' => $topic,
        'purpose' => $purpose,
        'status_tagging' => Source::STATUS_SUCCESS,
    ]);

    UserSourceSetting::create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => $status,
    ]);

    return $source;
}

it('returns default top_topics and recent widgets when aside preference is missing', function () {
    $widgets = app(AsidePreferenceService::class)->forUser($this->user);

    expect($widgets)->toBe([
        ['type' => 'top_topics', 'enabled' => true],
        ['type' => 'recent', 'enabled' => true],
    ]);
});

it('rejects unknown widget types, invalid topics, too many widgets, and too many topics', function () {
    $service = app(AsidePreferenceService::class);

    expect(fn () => $service->validateAndNormalize([
        ['type' => 'favorites', 'enabled' => true],
    ]))->toThrow(ValidationException::class);

    expect(fn () => $service->validateAndNormalize([
        ['type' => 'topics', 'enabled' => true, 'topics' => ['not-a-tag']],
    ]))->toThrow(ValidationException::class);

    expect(fn () => $service->validateAndNormalize([
        ['type' => 'topics', 'enabled' => true, 'topics' => ['publication']],
    ]))->toThrow(ValidationException::class);

    expect(fn () => $service->validateAndNormalize([
        ['type' => 'top_topics', 'enabled' => true],
        ['type' => 'recent', 'enabled' => true],
        ['type' => 'topics', 'enabled' => true, 'topics' => ['design']],
        ['type' => 'topics', 'enabled' => true, 'topics' => ['music']],
    ]))->toThrow(ValidationException::class);

    expect(fn () => $service->validateAndNormalize([
        ['type' => 'topics', 'enabled' => true, 'topics' => ['design', 'music', 'sports', 'travel', 'food', 'science']],
    ]))->toThrow(ValidationException::class);

    expect(fn () => $service->validateAndNormalize([
        ['type' => 'topics', 'enabled' => true, 'topics' => ['design'], 'title' => str_repeat('a', 25)],
    ]))->toThrow(ValidationException::class);
});

it('accepts browsable topics, purposes, and uncategorized in custom widget preferences', function () {
    $normalized = app(AsidePreferenceService::class)->validateAndNormalize([
        ['type' => 'topics', 'enabled' => true, 'topics' => ['design', 'store', 'uncategorized'], 'title' => '  My Mix  '],
    ]);

    expect($normalized)->toBe([
        [
            'type' => 'topics',
            'enabled' => true,
            'topics' => ['design', 'store', 'uncategorized'],
            'title' => 'My Mix',
        ],
    ]);
});

it('updates only the target preference key via setPreference without touching sibling keys', function () {
    $this->user->setPreference('aside', [
        'widgets' => [
            ['type' => 'recent', 'enabled' => true],
        ],
    ]);

    $fresh = $this->user->fresh();

    expect($fresh->preferences['auto_tagging'])->toBeTrue()
        ->and($fresh->preferences['appearance'])->toBe(['show_background' => false])
        ->and($fresh->preferences['aside']['widgets'])->toBe([
            ['type' => 'recent', 'enabled' => true],
        ]);
});

it('renders home aside widgets in configured order, skips disabled ones, and refreshes on event', function () {
    $design = asideSource($this->user, 'design');
    ExtractedEmail::factory()->create([
        'user_id' => $this->user->id,
        'source_id' => $design->id,
        'sent_at' => now()->subHour(),
        'engaged_at' => now()->subMinutes(10),
    ]);

    $this->user->setPreference('aside', [
        'widgets' => [
            ['type' => 'recent', 'enabled' => true],
            ['type' => 'top_topics', 'enabled' => false],
            ['type' => 'topics', 'enabled' => true, 'topics' => ['design'], 'title' => 'Design Feed'],
        ],
    ]);

    $component = Livewire::test(Home::class)
        ->assertSeeInOrder(['Recent', 'Design Feed'])
        ->assertDontSee('Top topics');

    $this->user->setPreference('aside', [
        'widgets' => [
            ['type' => 'top_topics', 'enabled' => true],
            ['type' => 'recent', 'enabled' => true],
        ],
    ]);

    $component->dispatch('aside-preferences-updated')
        ->assertSeeInOrder(['Top topics', 'Recent'])
        ->assertDontSee('Design Feed');
});

it('shows up to 8 sources across selected tags ordered by latest update, excludes disabled sources, and hides when auto-tagging is off', function () {
    $newest = asideSource($this->user, null, 'store');
    $newest->update(['source_name' => 'Store Newest']);
    ExtractedEmail::factory()->create([
        'user_id' => $this->user->id,
        'source_id' => $newest->id,
        'sent_at' => now()->subMinutes(5),
    ]);

    foreach (range(1, 9) as $i) {
        $src = asideSource($this->user, 'design');
        $src->update(['source_name' => "Design {$i}"]);
        ExtractedEmail::factory()->create([
            'user_id' => $this->user->id,
            'source_id' => $src->id,
            'sent_at' => now()->subHours($i),
        ]);
    }

    $disabled = asideSource($this->user, 'design', null, 'disabled');
    $disabled->update(['source_name' => 'Disabled Design Source']);
    ExtractedEmail::factory()->create([
        'user_id' => $this->user->id,
        'source_id' => $disabled->id,
        'sent_at' => now()->subMinute(),
    ]);

    $other = asideSource($this->user, 'sports');
    $other->update(['source_name' => 'Sports Source']);
    ExtractedEmail::factory()->create([
        'user_id' => $this->user->id,
        'source_id' => $other->id,
        'sent_at' => now()->subMinute(),
    ]);

    $widget = Livewire::test(Custom::class, ['topics' => ['design', 'store']])
        ->assertSeeInOrder(['Store Newest', 'Design 1', 'Design 7'])
        ->assertDontSee('Design 8')
        ->assertDontSee('Design 9')
        ->assertDontSee('Disabled Design Source')
        ->assertDontSee('Sports Source')
        ->assertDontSee('x-show="isFavorite"', escape: false)
        ->assertSee("aside-widget-has-items', { key: 'topics', hasItems: true }", escape: false);

    expect($widget->instance()->sources)->toHaveCount(8);

    $optedOut = User::factory()->create(['preferences' => ['auto_tagging' => false]]);
    $this->actingAs($optedOut);
    $optedOutDesign = asideSource($optedOut, 'design');
    $optedOutDesign->update(['source_name' => 'Hidden Opted Out Source']);
    ExtractedEmail::factory()->create([
        'user_id' => $optedOut->id,
        'source_id' => $optedOutDesign->id,
        'sent_at' => now()->subMinute(),
    ]);

    Livewire::test(Custom::class, ['topics' => ['design']])
        ->assertDontSee('Hidden Opted Out Source')
        ->assertSee("aside-widget-has-items', { key: 'topics', hasItems: false }", escape: false);
});

it('serves the home sidebar settings section and persists widget changes', function () {
    $this->get(route('settings.viewer', ['page' => 'aside']))
        ->assertOk()
        ->assertSee('Home')
        ->assertSee('Feed')
        ->assertSee('Sidebar');

    Livewire::test(AsideSettings::class)
        ->call('moveDown', 0)
        ->assertDispatched('aside-preferences-updated')
        ->call('openCustomEditor')
        ->set('customTitle', 'Reading List')
        ->call('toggleCustomTopic', 'design')
        ->call('saveCustomWidget')
        ->assertDispatched('aside-preferences-updated');

    $saved = $this->user->fresh()->preferences;

    expect($saved['appearance'])->toBe(['show_background' => false])
        ->and($saved['aside']['widgets'])->toBe([
            ['type' => 'recent', 'enabled' => true],
            ['type' => 'top_topics', 'enabled' => true],
            ['type' => 'topics', 'enabled' => true, 'topics' => ['design'], 'title' => 'Reading List'],
        ]);
});

it('disables topic widgets in settings when auto-tagging is off', function () {
    $optedOut = User::factory()->create(['preferences' => ['auto_tagging' => false]]);
    $this->actingAs($optedOut);

    Livewire::test(AsideSettings::class)
        ->assertSee('Describe my sources')
        ->call('toggleWidget', 0)
        ->assertNotDispatched('aside-preferences-updated');
});

it('drops only invalid widgets or invalid topic keys when reading preferences, keeping valid ones intact', function () {
    $this->user->setPreference('aside', [
        'widgets' => [
            ['type' => 'recent', 'enabled' => false],
            ['type' => 'unknown_widget', 'enabled' => true],
            ['type' => 'topics', 'enabled' => true, 'topics' => ['removed-topic', 'design'], 'title' => 'Kept'],
        ],
    ]);

    expect(app(AsidePreferenceService::class)->forUser($this->user->fresh()))->toBe([
        ['type' => 'recent', 'enabled' => false],
        ['type' => 'topics', 'enabled' => true, 'topics' => ['design'], 'title' => 'Kept'],
    ]);

    $this->user->setPreference('aside', [
        'widgets' => [
            ['type' => 'recent', 'enabled' => true],
            ['type' => 'topics', 'enabled' => true, 'topics' => ['only-invalid']],
        ],
    ]);

    expect(app(AsidePreferenceService::class)->forUser($this->user->fresh()))->toBe([
        ['type' => 'recent', 'enabled' => true],
    ]);
});

it('prevents persisting a topics widget from client-tampered state when auto-tagging is off', function () {
    $optedOut = User::factory()->create(['preferences' => ['auto_tagging' => false]]);
    $this->actingAs($optedOut);

    Livewire::test(AsideSettings::class)
        ->set('widgets', [
            ['type' => 'top_topics', 'enabled' => true],
            ['type' => 'recent', 'enabled' => true],
            ['type' => 'topics', 'enabled' => true, 'topics' => ['design'], 'title' => 'Tampered'],
        ])
        ->call('moveDown', 0);

    $saved = $optedOut->fresh()->preferences['aside']['widgets'];

    expect(collect($saved)->pluck('type')->all())->not->toContain('topics');
});
