<?php

declare(strict_types=1);

use App\Enums\SourceOrigin;
use App\Livewire\BaseUpdates;
use App\Livewire\Sources\Modals\Edit;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use Livewire\Attributes\Url;
use Livewire\Livewire;

/* Edit overlay must carry its own historyPath so browser back does not loop with the source layer. */
it('assigns a distinct canonical historyPath to the edit overlay layer instead of sharing the source URL', function () {
    $user = User::factory()->create();
    $source = Source::factory()->create();
    UserSourceSetting::create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => 'active',
    ]);

    $stack = $this->actingAs($user)
        ->get(route('sources.edit', $source))
        ->assertOk()
        ->viewData('viewerDeepLinkStack');

    $sourceLayer = $stack[1] ?? [];
    $editLayer = $stack[2] ?? [];

    expect($editLayer)
        ->toMatchArray([
            'overlay' => true,
            'historyPath' => "/sources/{$source->id}/edit",
        ])
        ->and($editLayer['url'] ?? null)->not->toBe($sourceLayer['url'] ?? null);
});

/* Cancel and Edit::save() must emit a single close-panel event. */
it('dispatches close-panel on edit cancel button and after saving changes', function () {
    $user = User::factory()->create();
    $source = Source::factory()->create([
        'source_name' => 'Old Name',
        'primary_domain' => 'example.com',
    ]);
    UserSourceSetting::create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => 'active',
    ]);

    $this->actingAs($user);

    // Cancel and Save live in the page header (sources/edit-panel); Save submits the form by id.
    $panel = view('sources.edit-panel', ['source' => $source])->render();
    expect($panel)
        ->toContain('x-on:click="$dispatch(\'close-panel\')"')
        ->toContain('form="edit-source-form"');

    Livewire::test(Edit::class, ['source' => $source])
        ->assertSeeHtml('id="edit-source-form"')
        ->set('name', 'Updated Name')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('close-panel');

    $setting = UserSourceSetting::where('user_id', $user->id)
        ->where('source_id', $source->id)
        ->first();

    expect($setting?->custom_name)->toBe('Updated Name');
});

/* Deep-link stack has 3 layers ([root, source, edit]) so popping Edit leaves [root, source]. */
it('preserves both root and source layers beneath the edit overlay on deep link', function () {
    $user = User::factory()->create();
    $source = Source::factory()->create();
    UserSourceSetting::create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => 'active',
    ]);

    $stack = $this->actingAs($user)
        ->get(route('sources.edit', $source))
        ->assertOk()
        ->viewData('viewerDeepLinkStack');

    $afterPop = array_slice($stack, 0, -1);

    expect($afterPop)->toHaveCount(2)
        ->and($afterPop[0]['context'] ?? null)->toBe('updates')
        ->and($afterPop[1]['context'] ?? null)->toBe('sources')
        ->and($afterPop[1]['sourceId'] ?? null)->toBe($source->id);
});

/* Mobile aside list deep links must mark the top layer mobileOnly + overlay. */
it('hydrates mobile aside list deep links with a mobileOnly overlay layer', function (string $context) {
    $user = User::factory()->create();

    $response = $this->actingAs($user)
        ->get(route('aside.list', ['context' => $context]))
        ->assertOk()
        ->assertViewIs('updates.index');

    $stack = $response->viewData('viewerDeepLinkStack');
    $topLayer = $stack[count($stack) - 1] ?? [];

    expect($topLayer)->toMatchArray([
        'context' => 'aside',
        'overlay' => true,
        'mobileOnly' => true,
        'historyPath' => "/{$context}/list",
    ]);
})->with([
    'updates context' => ['updates'],
    'favorites context' => ['favorites'],
    'watchlist context' => ['watchlist'],
]);

it('renders source edit as both fragment and full-page deep link and forbids non-owners', function () {
    $owner = User::factory()->create();
    $otherUser = User::factory()->create();
    $source = Source::factory()->create(['source_name' => 'Signal Weekly']);
    UserSourceSetting::create([
        'user_id' => $owner->id,
        'source_id' => $source->id,
        'status' => 'active',
    ]);

    $this->actingAs($owner)
        ->get(route('sources.edit', ['source' => $source, 'fragment' => 1]))
        ->assertOk()
        ->assertViewIs('sources.edit-panel')
        ->assertSee('Signal Weekly');

    $this->actingAs($owner)
        ->get(route('sources.edit', ['source' => $source]))
        ->assertOk()
        ->assertViewIs('updates.index');

    $this->actingAs($otherUser)
        ->get(route('sources.edit', ['source' => $source]))
        ->assertForbidden();
});

/* BaseUpdates::$page must not use #[Url(history: true)] or infinite scroll pollutes browser history. */
it('does not attach a Livewire Url attribute to BaseUpdates page property', function () {
    $reflection = new ReflectionProperty(BaseUpdates::class, 'page');
    $urlAttributes = $reflection->getAttributes(Url::class);

    expect($urlAttributes)->toBeEmpty();
});

/* Edit deep link must use ViewerStackBuilder so root and source layers match quickView. */
it('builds edit deep-link root and source layers identically to ViewerStackBuilder quickView', function () {
    $user = User::factory()->create();
    $source = Source::factory()->create();
    UserSourceSetting::create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => 'active',
    ]);

    $quickViewStack = $this->actingAs($user)
        ->get(route('sources.quickView', $source->slug))
        ->assertOk()
        ->viewData('viewerDeepLinkStack');

    $editStack = $this->actingAs($user)
        ->get(route('sources.edit', $source))
        ->assertOk()
        ->viewData('viewerDeepLinkStack');

    expect($editStack[0]['url'] ?? null)->toBe($quickViewStack[0]['url'])
        ->and(parse_url($editStack[0]['url'] ?? '', PHP_URL_PATH))->toBe('/updates')
        ->and($editStack[1]['url'] ?? null)->toBe($quickViewStack[1]['url'])
        ->and($editStack[1]['sourceId'] ?? null)->toBe($source->id);
});

/* Aside list deep-link root layer must use the page's normal root URL, not a .viewer fragment. */
it('builds aside list deep-link root layer with the same root URL as the normal page deep link', function (string $context, string $normalRoute) {
    $user = User::factory()->create();

    $normalStack = $this->actingAs($user)
        ->get(route($normalRoute))
        ->assertOk()
        ->viewData('viewerDeepLinkStack');

    $asideListStack = $this->actingAs($user)
        ->get(route('aside.list', ['context' => $context]))
        ->assertOk()
        ->viewData('viewerDeepLinkStack');

    expect($asideListStack[0]['url'] ?? null)->toBe($normalStack[0]['url'])
        ->and($asideListStack[0]['context'] ?? null)->toBe($normalStack[0]['context']);
})->with([
    'updates' => ['updates', 'updates.index'],
    'favorites' => ['favorites', 'feed.favorites'],
    'watchlist' => ['watchlist', 'feed.watchlist'],
]);

it('renders YouTube source URL as plain text, ignores URL mutations on save, and renders clickable topic pill', function () {
    $user = User::factory()->create([
        'preferences' => ['auto_tagging' => true],
    ]);
    $source = Source::factory()->create([
        'origin' => SourceOrigin::YouTube,
        'source_name' => 'Veritasium',
        'primary_domain' => 'youtube.com/@veritasium',
        'topic' => 'science',
        'status_tagging' => Source::STATUS_SUCCESS,
    ]);
    UserSourceSetting::create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => 'active',
    ]);

    $this->actingAs($user);

    Livewire::test(Edit::class, ['source' => $source])
        ->assertSee('https://youtube.com/@veritasium')
        ->assertDontSeeHtml('wire:model.live="url"')
        ->assertSee("context: 'topics'", escape: false)
        ->set('name', 'Veritasium Channel')
        ->set('url', 'https://attacker.example.com')
        ->call('save')
        ->assertHasNoErrors();

    $setting = UserSourceSetting::where('user_id', $user->id)
        ->where('source_id', $source->id)
        ->first();

    expect($setting?->custom_name)->toBe('Veritasium Channel')
        ->and($setting?->custom_domain)->toBeNull();
});

it('allows editing and saving the URL for non-YouTube sources', function () {
    $user = User::factory()->create();
    $source = Source::factory()->create([
        'origin' => SourceOrigin::Manual,
        'source_name' => 'Example Blog',
        'primary_domain' => 'example.com',
    ]);
    UserSourceSetting::create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => 'active',
    ]);

    $this->actingAs($user);

    Livewire::test(Edit::class, ['source' => $source])
        ->assertSeeHtml('wire:model.live="url"')
        ->set('name', 'Example Engineering')
        ->set('url', 'engineering.example.com')
        ->call('save')
        ->assertHasNoErrors();

    $setting = UserSourceSetting::where('user_id', $user->id)
        ->where('source_id', $source->id)
        ->first();

    expect($setting?->custom_name)->toBe('Example Engineering')
        ->and($setting?->custom_domain)->toBe('engineering.example.com');
});
