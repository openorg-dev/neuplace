<?php

use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;

test('guests are redirected from viewer aside layer', function () {
    $this->get(route('viewer.aside', 'recent'))
        ->assertRedirect(route('login'));
});

test('authenticated user can render valid aside layers with viewer layout', function (string $aside, string $expectedTitle) {
    $user = User::factory()->create();

    $response = $this->actingAs($user)
        ->get(route('viewer.aside', ['aside' => $aside, 'fragment' => 1, 'layerKey' => 'abc123']));

    $response->assertOk();
    $response->assertSee($expectedTitle);
    $response->assertSee('layer-abc123-', false);
})->with([
    'recent' => ['recent', 'Browse'],
    'favorites' => ['favorites', 'Favorites'],
    'watchlist' => ['watchlist', 'Watchlist'],
]);

test('settings and unknown aside layers return 404', function (string $aside) {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('viewer.aside', $aside))
        ->assertNotFound();
})->with(['settings', 'nonexistent']);

test('aside list deep link hydrates viewerDeepLinkStack with root and mobileOnly aside overlay', function (string $context) {
    $user = User::factory()->create();

    $response = $this->actingAs($user)
        ->get(route('aside.list', ['context' => $context]));

    $response->assertOk();
    $response->assertViewHas('mode', 'updates');
    $response->assertViewHas('viewerDeepLinkStack', function (array $stack) use ($context): bool {
        $expectedCount = $context === 'updates' ? 2 : 3;
        $last = $stack[count($stack) - 1] ?? [];

        return count($stack) === $expectedCount
            && ($stack[0]['context'] ?? null) === 'updates'
            && ($context === 'updates' || ($stack[1]['context'] ?? null) === $context)
            && ($last['context'] ?? null) === 'aside'
            && ($last['overlay'] ?? false) === true
            && ($last['mobileOnly'] ?? false) === true
            && ($last['historyPath'] ?? null) === "/{$context}/list";
    });
})->with(['updates', 'favorites', 'watchlist']);

test('source edit route renders fragment and full page deep link for owner, 403 for others, and 404 when missing', function () {
    $owner = User::factory()->create();
    $otherUser = User::factory()->create();
    $source = Source::factory()->create();

    UserSourceSetting::create([
        'user_id' => $owner->id,
        'source_id' => $source->id,
        'status' => 'active',
    ]);

    $this->actingAs($owner)
        ->get(route('sources.edit', ['source' => $source, 'fragment' => 1]))
        ->assertOk()
        ->assertSee($source->name);

    $this->actingAs($owner)
        ->get(route('sources.edit', ['source' => $source]))
        ->assertOk()
        ->assertViewHas('viewerDeepLinkStack', function (array $stack) use ($source): bool {
            return count($stack) === 3
                && ($stack[0]['context'] ?? null) === 'updates'
                && ($stack[1]['sourceId'] ?? null) === $source->id
                && ($stack[2]['overlay'] ?? false) === true
                && ($stack[2]['historyPath'] ?? null) === "/sources/{$source->id}/edit";
        });

    $this->actingAs($otherUser)
        ->get(route('sources.edit', ['source' => $source]))
        ->assertForbidden();

    $this->actingAs($owner)
        ->get('/sources/999999/edit')
        ->assertNotFound();
});

test('aside layer shows the standard page header and the shell close button shows on mobile overlays', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('viewer.aside', ['aside' => 'recent', 'fragment' => 1, 'layerKey' => 'abc123']))
        ->assertOk()
        ->assertSee('Browse')
        ->assertDontSee('<h1 class="sr-only">Browse</h1>', false);

    $this->actingAs($user)
        ->get(route('viewer.aside', ['aside' => 'favorites', 'fragment' => 1, 'layerKey' => 'abc123']))
        ->assertOk()
        ->assertSee('Browse')
        ->assertSee('Favorites')
        ->assertSee('text-zinc-300', false);

    $this->actingAs($user)
        ->get(route('aside.list', ['context' => 'updates']))
        ->assertOk()
        ->assertSee('class="flex shrink-0 pointer-events-auto"', false)
        ->assertSee('aria-label="Back"', false)
        ->assertSee('$store.stackViewer.pop()', false);
});

test('aside items use mobile touch target classes without changing desktop size', function () {
    $user = User::factory()->create();
    $source = Source::factory()->create(['source_name' => 'Touch Target Source']);
    UserSourceSetting::create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => 'active',
        'is_favorite' => true,
    ]);

    $this->actingAs($user)
        ->get(route('viewer.aside', ['aside' => 'favorites', 'fragment' => 1, 'layerKey' => 'abc123']))
        ->assertOk()
        ->assertSee('Touch Target Source')
        ->assertSee('max-lg:h-12', false)
        ->assertDontSee('max-lg:text-base', false);
});
