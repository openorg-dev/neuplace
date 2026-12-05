<?php

declare(strict_types=1);

use App\Models\ExtractedEmail;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    DB::statement('PRAGMA ignore_check_constraints = 1;');
});

it('renders watched sources in the Watchlist shell of x-viewer without falling back to favorites', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $favoriteSource = Source::factory()->create(['source_name' => 'Favorite Only Source']);
    UserSourceSetting::create([
        'user_id' => $user->id,
        'source_id' => $favoriteSource->id,
        'status' => 'active',
        'is_favorite' => true,
        'watchlist_type' => null,
    ]);
    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $favoriteSource->id,
        'sent_at' => now()->subMinutes(10),
        'read_at' => null,
    ]);

    $watchedSource = Source::factory()->create(['source_name' => 'Watched Only Source']);
    UserSourceSetting::create([
        'user_id' => $user->id,
        'source_id' => $watchedSource->id,
        'status' => 'active',
        'is_favorite' => false,
        'watchlist_type' => 'all',
    ]);
    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $watchedSource->id,
        'sent_at' => now()->subMinutes(5),
        'read_at' => null,
    ]);

    $html = (string) $this->blade('<x-viewer />');

    preg_match('/<aside\b[^>]*aria-label="Watchlist"[^>]*>.*?<\/aside>/s', $html, $watchlistAside);
    preg_match('/<aside\b[^>]*aria-label="Favorites"[^>]*>.*?<\/aside>/s', $html, $favoritesAside);

    expect($watchlistAside[0] ?? '')->not->toBe('')
        ->toContain('Watched Only Source')
        ->toContain("key: 'watchlist', hasItems: true")
        ->not->toContain('Favorite Only Source');

    expect($favoritesAside[0] ?? '')->not->toBe('')
        ->toContain('Favorite Only Source')
        ->not->toContain('Watched Only Source');
});
