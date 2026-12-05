<?php

declare(strict_types=1);

use App\Domain\Sources\DTO\SourceDTO;
use App\Livewire\GlobalSearch;
use App\Livewire\Sources\Show;
use App\Models\ExtractedEmail;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use App\Services\Presenters\SourceSpotlightPresenter;
use App\Services\SourceInsightsService;
use App\Services\SourceService;
use App\Services\SourceSpotlightService;
use App\Services\Viewer\SourcePayloadBuilder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    $pdo = DB::connection()->getPdo();
    if (method_exists($pdo, 'sqliteCreateFunction')) {
        $pdo->sqliteCreateFunction('regexp', fn (string $pattern, ?string $value): int => preg_match('/'.$pattern.'/i', (string) $value) ? 1 : 0, 2);
        $pdo->sqliteCreateFunction('HOUR', fn (?string $dt): int => $dt ? (int) date('G', strtotime($dt)) : 0, 1);
        $pdo->sqliteCreateFunction('FLOOR', fn (float|int|null $n): int => (int) floor((float) $n), 1);
    }

    $this->userA = User::factory()->create();
    $this->userB = User::factory()->create();

    $this->sharedSource = Source::factory()->create([
        'source_name' => 'Shared Security Digest',
        'slug' => 'shared-security-digest',
        'primary_domain' => 'securitydigest.example.com',
    ]);

    $this->settingA = UserSourceSetting::create([
        'user_id' => $this->userA->id,
        'source_id' => $this->sharedSource->id,
        'status' => 'active',
        'is_favorite' => true,
        'last_viewed_at' => now()->subDays(2),
    ]);

    $this->settingB = UserSourceSetting::create([
        'user_id' => $this->userB->id,
        'source_id' => $this->sharedSource->id,
        'status' => 'active',
        'is_favorite' => true,
        'last_viewed_at' => now()->subDays(2),
    ]);
});

it('isolates latest_sent_at in GlobalSearch when another user has a newer email or when user has no emails', function () {
    config(['scout.driver' => 'database']);

    $userBSentAt = now()->subMinutes(5)->startOfSecond();

    ExtractedEmail::factory()->create([
        'user_id' => $this->userB->id,
        'source_id' => $this->sharedSource->id,
        'subject' => 'Digest issue for B',
        'sent_at' => $userBSentAt,
    ]);

    // Case 1: User A has zero emails from the shared source
    $componentZero = Livewire::actingAs($this->userA)
        ->test(GlobalSearch::class)
        ->set('query', 'Shared Security Digest');

    $sourcesZero = $componentZero->get('sources');
    expect($sourcesZero)->toHaveCount(1)
        ->and($sourcesZero[0]['id'])->toBe($this->sharedSource->id)
        ->and($sourcesZero[0]['latest_sent_at'])->toBeNull();

    // Case 2: User A has an older email than User B
    $userASentAt = now()->subDays(5)->startOfSecond();
    ExtractedEmail::factory()->create([
        'user_id' => $this->userA->id,
        'source_id' => $this->sharedSource->id,
        'subject' => 'Digest issue for A',
        'sent_at' => $userASentAt,
    ]);

    $componentOlder = Livewire::actingAs($this->userA)
        ->test(GlobalSearch::class)
        ->set('query', 'Shared Security Digest');

    $sourcesOlder = $componentOlder->get('sources');
    expect($sourcesOlder)->toHaveCount(1)
        ->and($sourcesOlder[0]['latest_sent_at'])->toBe($userASentAt->toDateTimeString());
});

it('isolates latest_sent_at and has_new_since_visit in SourceService, SourceDTO, and SourcePayloadBuilder', function () {
    $userBSentAt = now()->subMinutes(10)->startOfSecond();

    ExtractedEmail::factory()->create([
        'user_id' => $this->userB->id,
        'source_id' => $this->sharedSource->id,
        'subject' => 'Regular content for User B',
        'sent_at' => $userBSentAt,
    ]);

    $sourceService = app(SourceService::class);

    // User A has no emails yet -> must not fall back to User B's email or light the blue dot
    $paginatedZero = $sourceService->getUserSourcesWithPagination($this->userA->id);
    $modelZero = $paginatedZero->getCollection()->firstWhere('id', $this->sharedSource->id);
    $dtoZero = SourceDTO::fromModel($modelZero);
    $payloadZero = SourcePayloadBuilder::build($modelZero);

    expect($dtoZero->latest_sent_at)->toBeNull()
        ->and($dtoZero->has_new_since_visit)->toBeFalse()
        ->and($payloadZero['source']['latest_sent_at'])->toBeNull();

    // User A receives an email older than their last_viewed_at (2 days ago)
    $userAOlderSentAt = now()->subDays(4)->startOfSecond();
    ExtractedEmail::factory()->create([
        'user_id' => $this->userA->id,
        'source_id' => $this->sharedSource->id,
        'subject' => 'Older content for User A',
        'sent_at' => $userAOlderSentAt,
        'engaged_at' => $userAOlderSentAt,
    ]);

    $favoriteSource = $sourceService->getUserFavoritesWithCounts($this->userA->id, useCache: false)
        ->firstWhere('id', $this->sharedSource->id);
    $dtoOlder = SourceDTO::fromModel($favoriteSource);

    expect($dtoOlder->latest_sent_at)->toBe($userAOlderSentAt->toDateTimeString())
        ->and($dtoOlder->has_new_since_visit)->toBeFalse();
});

it('isolates Spotlight ranking, SourceSpotlightPresenter, and queue-context SourceInsightsService across users', function () {
    $userBSentAt = now()->subMinutes(3)->startOfSecond();
    $userASentAt = now()->subDays(6)->startOfSecond();

    for ($i = 0; $i < 6; $i++) {
        ExtractedEmail::factory()->create([
            'user_id' => $this->userB->id,
            'source_id' => $this->sharedSource->id,
            'subject' => "High frequency update {$i} for B",
            'sent_at' => $userBSentAt,
            'created_at' => now()->subHours(2),
        ]);

        ExtractedEmail::factory()->create([
            'user_id' => $this->userA->id,
            'source_id' => $this->sharedSource->id,
            'subject' => "Older update {$i} for A",
            'sent_at' => $userASentAt,
            'created_at' => now()->subDays(6),
            'engaged_at' => now()->subDays(5),
        ]);
    }

    $spotlightData = app(SourceSpotlightService::class)->getForUser($this->userA->id, 12);
    $presented = app(SourceSpotlightPresenter::class)->present($spotlightData['sources'], $this->userA);

    expect($presented)->toHaveCount(1)
        ->and($presented[0]['source']['latest_sent_at'])->toBe($userASentAt->toDateTimeString())
        ->and($presented[0]['source']['latest_sent_at'])->not->toBe($userBSentAt->toDateTimeString());

    $highActivityForA = app(SourceInsightsService::class)->getHighActivitySources($this->userA->id);
    expect($highActivityForA)->toHaveCount(1)
        ->and($highActivityForA->first()->last_email_sent)->toBe($userASentAt->toDateTimeString());

    // Queue / CLI context: no authenticated user, raw Source model without preselected last_email_sent
    Auth::logout();
    $rawSource = Source::query()
        ->with(['userSettings' => fn ($q) => $q->where('user_id', $this->userA->id)])
        ->findOrFail($this->sharedSource->id);

    $insights = app(SourceInsightsService::class)->getInsightsForSources($this->userA->id, collect([$rawSource]));
    expect($rawSource->last_email_sent)->toBe($userASentAt->toDateTimeString())
        ->and($insights->first()->source_id)->toBe($this->sharedSource->id);
});

it('isolates latest_sent_at on the Sources Show Livewire component', function () {
    $userBSentAt = now()->subMinutes(2)->startOfSecond();

    ExtractedEmail::factory()->create([
        'user_id' => $this->userB->id,
        'source_id' => $this->sharedSource->id,
        'subject' => 'Secret newsletter for B',
        'sent_at' => $userBSentAt,
    ]);

    $component = Livewire::actingAs($this->userA)
        ->test(Show::class, ['source' => $this->sharedSource]);

    $sourceData = $component->get('sourceData');
    expect($sourceData['id'])->toBe($this->sharedSource->id)
        ->and($sourceData['latest_sent_at'])->toBeNull()
        ->and($sourceData['has_new_since_visit'])->toBeFalse();
});

it('resets latest_sent_at to null when a user soft-deletes their only email without falling back to another user', function () {
    $userBSentAt = now()->subMinutes(5)->startOfSecond();
    $userASentAt = now()->subHour()->startOfSecond();

    ExtractedEmail::factory()->create([
        'user_id' => $this->userB->id,
        'source_id' => $this->sharedSource->id,
        'subject' => 'Active email for B',
        'sent_at' => $userBSentAt,
    ]);

    $emailA = ExtractedEmail::factory()->create([
        'user_id' => $this->userA->id,
        'source_id' => $this->sharedSource->id,
        'subject' => 'Only email for A',
        'sent_at' => $userASentAt,
    ]);

    $beforeDelete = Source::query()
        ->withLastEmailSent($this->userA->id)
        ->with(['userSettings' => fn ($q) => $q->where('user_id', $this->userA->id)])
        ->findOrFail($this->sharedSource->id);

    expect(SourceDTO::fromModel($beforeDelete)->latest_sent_at)->toBe($userASentAt->toDateTimeString())
        ->and(SourceDTO::fromModel($beforeDelete)->has_new_since_visit)->toBeTrue();

    $emailA->delete();

    $afterDelete = Source::query()
        ->withLastEmailSent($this->userA->id)
        ->with(['userSettings' => fn ($q) => $q->where('user_id', $this->userA->id)])
        ->findOrFail($this->sharedSource->id);

    $dtoAfter = SourceDTO::fromModel($afterDelete);
    expect($dtoAfter->latest_sent_at)->toBeNull()
        ->and($dtoAfter->has_new_since_visit)->toBeFalse();
});
