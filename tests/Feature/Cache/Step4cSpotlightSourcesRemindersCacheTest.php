<?php

declare(strict_types=1);

use App\Events\Cache\SourcesChanged;
use App\Events\Cache\SourceSettingsChanged;
use App\Events\Cache\UpdatesDeleted;
use App\Events\Cache\UpdatesRead;
use App\Models\ExtractedEmail;
use App\Models\Reminder;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use App\Services\ReminderService;
use App\Services\SourceSpotlightService;
use App\Services\UpdateCleanupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();

    $pdo = DB::connection()->getPdo();
    if (method_exists($pdo, 'sqliteCreateFunction')) {
        $pdo->sqliteCreateFunction('regexp', fn (string $pattern, ?string $value): int => preg_match('/'.$pattern.'/i', (string) $value) ? 1 : 0, 2);
        $pdo->sqliteCreateFunction('HOUR', fn (?string $dt): int => $dt ? (int) date('G', strtotime($dt)) : 0, 1);
        $pdo->sqliteCreateFunction('FLOOR', fn (float|int|null $n): int => (int) floor((float) $n), 1);
    }
});

it('recomputes SourceSpotlightService recommendations on cache invalidation events', function (callable $dispatchEvent) {
    $user = User::factory()->create();
    $source1 = Source::factory()->create();
    UserSourceSetting::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source1->id,
        'status' => 'active',
    ]);
    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source1->id,
        'sent_at' => now()->subMinutes(10),
        'read_at' => null,
    ]);

    $spotlight = app(SourceSpotlightService::class);
    $initialIds = $spotlight->getForUser($user->id, 5)['sources']->pluck('id')->all();
    expect($initialIds)->toBe([$source1->id]);

    $source2 = Source::factory()->create();
    UserSourceSetting::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source2->id,
        'status' => 'active',
    ]);
    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source2->id,
        'sent_at' => now()->subMinute(),
        'read_at' => null,
    ]);

    $dispatchEvent($user->id, $source1->id);

    $refreshedIds = $spotlight->getForUser($user->id, 5)['sources']->pluck('id')->all();
    expect($refreshedIds)->toContain($source2->id);
})->with([
    'UpdatesRead' => [fn (int $userId) => UpdatesRead::dispatch($userId, 'all')],
    'SourcesChanged' => [fn (int $userId) => SourcesChanged::dispatch($userId)],
    'SourceSettingsChanged' => [fn (int $userId, int $sourceId) => SourceSettingsChanged::dispatch($userId, $sourceId)],
    'UpdatesDeleted' => [fn (int $userId) => UpdatesDeleted::dispatch($userId)],
]);

it('clears all SourceSpotlightService limit variants including non-standard limits like 7', function () {
    $user = User::factory()->create();
    $source1 = Source::factory()->create();
    UserSourceSetting::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source1->id,
        'status' => 'active',
    ]);
    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source1->id,
        'sent_at' => now()->subMinutes(10),
        'read_at' => null,
    ]);

    $spotlight = app(SourceSpotlightService::class);
    expect($spotlight->getForUser($user->id, 5)['sources']->pluck('id')->all())->toBe([$source1->id])
        ->and($spotlight->getForUser($user->id, 7)['sources']->pluck('id')->all())->toBe([$source1->id]);

    $source2 = Source::factory()->create();
    UserSourceSetting::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source2->id,
        'status' => 'active',
    ]);
    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source2->id,
        'sent_at' => now()->subMinute(),
        'read_at' => null,
    ]);

    SourceSpotlightService::clearUserCache($user->id);

    expect($spotlight->getForUser($user->id, 5)['sources']->pluck('id')->all())->toContain($source2->id)
        ->and($spotlight->getForUser($user->id, 7)['sources']->pluck('id')->all())->toContain($source2->id);
});

it('keeps ReminderService::getReminders fresh across create, delete, deleteByEmail, perPage 25, and page 60', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $source = Source::factory()->create();
    $email = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
    ]);

    $reminderService = app(ReminderService::class);

    // Prime perPage=25 and page=60 variants while empty
    expect($reminderService->getReminders($user->id, page: 1, perPage: 25)->total())->toBe(0)
        ->and($reminderService->getReminders($user->id, page: 60, perPage: 10)->total())->toBe(0);

    // createReminder invalidates both non-standard perPage and page > 50
    $reminder = $reminderService->createReminder($user->id, $email->id);
    expect($reminderService->getReminders($user->id, page: 1, perPage: 25)->total())->toBe(1)
        ->and($reminderService->getReminders($user->id, page: 60, perPage: 10)->total())->toBe(1);

    // deleteReminder invalidates
    $reminderService->deleteReminder($user->id, $reminder->id);
    expect($reminderService->getReminders($user->id, page: 1, perPage: 25)->total())->toBe(0);

    // create again, then deleteReminderByEmail invalidates
    $email2 = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
    ]);
    $reminderService->createReminder($user->id, $email2->id);
    expect($reminderService->getReminders($user->id, page: 1, perPage: 25)->total())->toBe(1);

    expect($reminderService->deleteReminderByEmail($user->id, $email2->id))->toBeTrue()
        ->and($reminderService->getReminders($user->id, page: 1, perPage: 25)->total())->toBe(0);
});

it('invalidates ReminderPagesCache on SourcesChanged and UpdatesDeleted events', function (callable $dispatchEvent) {
    $user = User::factory()->create();
    $source = Source::factory()->create();
    $email = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
    ]);

    $reminderService = app(ReminderService::class);
    expect($reminderService->getReminders($user->id, page: 1, perPage: 10)->total())->toBe(0);

    Reminder::create([
        'user_id' => $user->id,
        'email_id' => $email->id,
        'remind_until' => now()->addDays(7),
    ]);

    $dispatchEvent($user->id);

    expect($reminderService->getReminders($user->id, page: 1, perPage: 10)->total())->toBe(1);
})->with([
    'SourcesChanged' => [fn (int $userId) => SourcesChanged::dispatch($userId)],
    'UpdatesDeleted' => [fn (int $userId) => UpdatesDeleted::dispatch($userId)],
]);

it('invalidates reminder pages when UpdateCleanupService::cleanupEmailRelations runs', function () {
    $user = User::factory()->create();
    $source = Source::factory()->create();
    $email = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
    ]);

    Reminder::create([
        'user_id' => $user->id,
        'email_id' => $email->id,
        'remind_until' => now()->addDays(7),
    ]);

    $reminderService = app(ReminderService::class);
    expect($reminderService->getReminders($user->id, page: 1, perPage: 10)->total())->toBe(1);

    app(UpdateCleanupService::class)->cleanupEmailRelations($email->id);

    expect($reminderService->getReminders($user->id, page: 1, perPage: 10)->total())->toBe(0);
});
