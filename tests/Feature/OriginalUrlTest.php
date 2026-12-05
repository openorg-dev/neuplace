<?php

declare(strict_types=1);

use App\Domain\Updates\DTO\UpdateDTO;
use App\Livewire\GlobalSearch;
use App\Livewire\Sources\ReaderLatest;
use App\Livewire\Sources\ReaderTopic;
use App\Livewire\Sources\ViewerList;
use App\Livewire\Topics\TopicList;
use App\Livewire\UserUpdates;
use App\Models\ExtractedEmail;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use App\Services\Viewer\ViewerStackBuilder;
use App\Support\OriginalUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    if (DB::getDriverName() === 'sqlite') {
        DB::statement('PRAGMA ignore_check_constraints = 1;');
    }

    $this->user = User::factory()->create([
        'preferences' => ['auto_tagging' => true],
    ]);
    $this->actingAs($this->user);
});

function createActiveSourceForOriginalUrl(User $user, array $attributes = []): Source
{
    $source = Source::factory()->create(array_merge([
        'source_type' => 'rss',
        'topic' => 'design',
        'purpose' => 'publication',
        'status_tagging' => Source::STATUS_SUCCESS,
    ], $attributes));

    UserSourceSetting::create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => 'active',
    ]);

    return $source;
}

describe('OriginalUrl::forPublicId', function () {
    it('returns valid https and http original_url for the authenticated user', function () {
        $source = createActiveSourceForOriginalUrl($this->user);

        $httpsEmail = ExtractedEmail::factory()->create([
            'user_id' => $this->user->id,
            'source_id' => $source->id,
            'original_url' => 'https://example.com/articles/hello-world?ref=rss',
        ]);

        $httpEmail = ExtractedEmail::factory()->create([
            'user_id' => $this->user->id,
            'source_id' => $source->id,
            'original_url' => 'http://example.org/post/123',
        ]);

        expect(OriginalUrl::forPublicId($httpsEmail->public_id))
            ->toBe('https://example.com/articles/hello-world?ref=rss');

        expect(OriginalUrl::forPublicId($httpEmail->public_id))
            ->toBe('http://example.org/post/123');
    });

    it('returns null for non-http schemes, schemeless, empty, or null values', function (?string $rawUrl) {
        $source = createActiveSourceForOriginalUrl($this->user);

        $email = ExtractedEmail::factory()->create([
            'user_id' => $this->user->id,
            'source_id' => $source->id,
            'original_url' => $rawUrl,
        ]);

        expect(OriginalUrl::forPublicId($email->public_id))->toBeNull();
    })->with([
        'javascript scheme' => ['javascript:alert(1)'],
        'data scheme' => ['data:text/html,<script>alert(1)</script>'],
        'schemeless url' => ['example.com/article'],
        'empty string' => [''],
        'whitespace only' => ['   '],
        'null original_url' => [null],
    ]);

    it('returns null when public_id is null or empty or unknown', function () {
        expect(OriginalUrl::forPublicId(null))->toBeNull();
        expect(OriginalUrl::forPublicId(''))->toBeNull();
        expect(OriginalUrl::forPublicId('non-existent-public-id'))->toBeNull();
    });

    it('returns null for another user record', function () {
        $otherUser = User::factory()->create();
        $source = createActiveSourceForOriginalUrl($otherUser);

        $otherEmail = ExtractedEmail::factory()->create([
            'user_id' => $otherUser->id,
            'source_id' => $source->id,
            'original_url' => 'https://example.com/private-rss-item',
        ]);

        expect(OriginalUrl::forPublicId($otherEmail->public_id))->toBeNull();
    });

    it('returns original_url for soft-deleted own record', function () {
        $source = createActiveSourceForOriginalUrl($this->user);

        $trashedEmail = ExtractedEmail::factory()->create([
            'user_id' => $this->user->id,
            'source_id' => $source->id,
            'original_url' => 'https://example.com/trashed-article',
        ]);
        $trashedEmail->delete();

        expect(OriginalUrl::forPublicId($trashedEmail->public_id))
            ->toBe('https://example.com/trashed-article');
    });
});

describe('ui.stack.push originalUrl payload across all 7 paths', function () {
    it('includes originalUrl in BaseUpdates (UserUpdates) for RSS and null for newsletter', function () {
        $rssSource = createActiveSourceForOriginalUrl($this->user, ['source_type' => 'rss']);
        $newsletterSource = createActiveSourceForOriginalUrl($this->user, ['source_type' => 'email']);

        $rssEmail = ExtractedEmail::factory()->create([
            'user_id' => $this->user->id,
            'source_id' => $rssSource->id,
            'source_type' => 'rss',
            'original_url' => 'https://example.com/base-updates-rss',
            'sent_at' => now()->subMinutes(5),
        ]);

        $newsletterEmail = ExtractedEmail::factory()->create([
            'user_id' => $this->user->id,
            'source_id' => $newsletterSource->id,
            'source_type' => 'email',
            'original_url' => null,
            'sent_at' => now()->subMinutes(10),
        ]);

        Livewire::test(UserUpdates::class)
            ->call('selectListItem', $rssEmail->id)
            ->assertDispatched('ui.stack.push', function (string $event, array $params): bool {
                $payload = $params[0] ?? [];

                return ($payload['type'] ?? null) === 'iframe'
                    && array_key_exists('originalUrl', $payload)
                    && $payload['originalUrl'] === 'https://example.com/base-updates-rss';
            });

        Livewire::test(UserUpdates::class)
            ->call('selectListItem', $newsletterEmail->id)
            ->assertDispatched('ui.stack.push', function (string $event, array $params): bool {
                $payload = $params[0] ?? [];

                return ($payload['type'] ?? null) === 'iframe'
                    && array_key_exists('originalUrl', $payload)
                    && $payload['originalUrl'] === null;
            });
    });

    it('includes originalUrl in Sources/ViewerList for RSS and null for newsletter', function () {
        $rssSource = createActiveSourceForOriginalUrl($this->user, ['source_type' => 'rss']);
        $newsletterSource = createActiveSourceForOriginalUrl($this->user, ['source_type' => 'email']);

        $rssEmail = ExtractedEmail::factory()->create([
            'user_id' => $this->user->id,
            'source_id' => $rssSource->id,
            'source_type' => 'rss',
            'original_url' => 'https://example.com/viewer-list-rss',
            'sent_at' => now()->subMinutes(5),
        ]);

        $newsletterEmail = ExtractedEmail::factory()->create([
            'user_id' => $this->user->id,
            'source_id' => $newsletterSource->id,
            'source_type' => 'email',
            'original_url' => null,
            'sent_at' => now()->subMinutes(5),
        ]);

        Livewire::test(ViewerList::class, ['sourceId' => $rssSource->id])
            ->call('selectListItem', $rssEmail->id)
            ->assertDispatched('ui.stack.push', function (string $event, array $params): bool {
                $payload = $params[0] ?? [];

                return ($payload['type'] ?? null) === 'iframe'
                    && array_key_exists('originalUrl', $payload)
                    && $payload['originalUrl'] === 'https://example.com/viewer-list-rss';
            });

        Livewire::test(ViewerList::class, ['sourceId' => $newsletterSource->id])
            ->call('selectListItem', $newsletterEmail->id)
            ->assertDispatched('ui.stack.push', function (string $event, array $params): bool {
                $payload = $params[0] ?? [];

                return ($payload['type'] ?? null) === 'iframe'
                    && array_key_exists('originalUrl', $payload)
                    && $payload['originalUrl'] === null;
            });
    });

    it('includes originalUrl in Sources/ReaderLatest for RSS and null for newsletter', function () {
        $rssSource = createActiveSourceForOriginalUrl($this->user, ['source_type' => 'rss']);
        $newsletterSource = createActiveSourceForOriginalUrl($this->user, ['source_type' => 'email']);

        $rssEmail = ExtractedEmail::factory()->create([
            'user_id' => $this->user->id,
            'source_id' => $rssSource->id,
            'source_type' => 'rss',
            'original_url' => 'https://example.com/reader-latest-rss',
            'sent_at' => now()->subMinutes(5),
        ]);

        $newsletterEmail = ExtractedEmail::factory()->create([
            'user_id' => $this->user->id,
            'source_id' => $newsletterSource->id,
            'source_type' => 'email',
            'original_url' => null,
            'sent_at' => now()->subMinutes(5),
        ]);

        Livewire::test(ReaderLatest::class, ['sourceId' => $rssSource->id])
            ->call('selectListItem', $rssEmail->id, 'latest')
            ->assertDispatched('ui.stack.push', function (string $event, array $params): bool {
                $payload = $params[0] ?? [];

                return ($payload['type'] ?? null) === 'iframe'
                    && array_key_exists('originalUrl', $payload)
                    && $payload['originalUrl'] === 'https://example.com/reader-latest-rss';
            });

        Livewire::test(ReaderLatest::class, ['sourceId' => $newsletterSource->id])
            ->call('selectListItem', $newsletterEmail->id, 'latest')
            ->assertDispatched('ui.stack.push', function (string $event, array $params): bool {
                $payload = $params[0] ?? [];

                return ($payload['type'] ?? null) === 'iframe'
                    && array_key_exists('originalUrl', $payload)
                    && $payload['originalUrl'] === null;
            });
    });

    it('includes originalUrl in Sources/ReaderTopic for RSS and null for newsletter', function () {
        $currentSource = createActiveSourceForOriginalUrl($this->user, [
            'source_name' => 'Current Design Source',
            'topic' => 'design',
        ]);
        $peerRssSource = createActiveSourceForOriginalUrl($this->user, [
            'source_name' => 'Peer RSS Design',
            'source_type' => 'rss',
            'topic' => 'design',
        ]);
        $peerNewsletterSource = createActiveSourceForOriginalUrl($this->user, [
            'source_name' => 'Peer Newsletter Design',
            'source_type' => 'email',
            'topic' => 'design',
        ]);

        $currentEmail = ExtractedEmail::factory()->create([
            'user_id' => $this->user->id,
            'source_id' => $currentSource->id,
            'sent_at' => now()->subMinutes(2),
        ]);

        $rssEmail = ExtractedEmail::factory()->create([
            'user_id' => $this->user->id,
            'source_id' => $peerRssSource->id,
            'source_type' => 'rss',
            'original_url' => 'https://example.com/reader-topic-rss',
            'sent_at' => now()->subMinutes(5),
        ]);

        $newsletterEmail = ExtractedEmail::factory()->create([
            'user_id' => $this->user->id,
            'source_id' => $peerNewsletterSource->id,
            'source_type' => 'email',
            'original_url' => null,
            'sent_at' => now()->subMinutes(10),
        ]);

        Livewire::test(ReaderTopic::class, [
            'sourceId' => $currentSource->id,
            'currentUpdateId' => $currentEmail->id,
        ])
            ->call('selectListItem', $rssEmail->id, 'topic')
            ->assertDispatched('ui.stack.push', function (string $event, array $params): bool {
                $payload = $params[0] ?? [];

                return ($payload['type'] ?? null) === 'iframe'
                    && array_key_exists('originalUrl', $payload)
                    && $payload['originalUrl'] === 'https://example.com/reader-topic-rss';
            });

        Livewire::test(ReaderTopic::class, [
            'sourceId' => $currentSource->id,
            'currentUpdateId' => $currentEmail->id,
        ])
            ->call('selectListItem', $newsletterEmail->id, 'topic')
            ->assertDispatched('ui.stack.push', function (string $event, array $params): bool {
                $payload = $params[0] ?? [];

                return ($payload['type'] ?? null) === 'iframe'
                    && array_key_exists('originalUrl', $payload)
                    && $payload['originalUrl'] === null;
            });
    });

    it('includes originalUrl in GlobalSearch for RSS and null for newsletter', function () {
        $rssSource = createActiveSourceForOriginalUrl($this->user, ['source_type' => 'rss']);
        $newsletterSource = createActiveSourceForOriginalUrl($this->user, ['source_type' => 'email']);

        $rssEmail = ExtractedEmail::factory()->create([
            'user_id' => $this->user->id,
            'source_id' => $rssSource->id,
            'source_type' => 'rss',
            'original_url' => 'https://example.com/global-search-rss',
            'sent_at' => now()->subMinutes(5),
        ]);
        $rssEmail->load('source');

        $newsletterEmail = ExtractedEmail::factory()->create([
            'user_id' => $this->user->id,
            'source_id' => $newsletterSource->id,
            'source_type' => 'email',
            'original_url' => null,
            'sent_at' => now()->subMinutes(10),
        ]);
        $newsletterEmail->load('source');

        $searchUpdates = [
            UpdateDTO::fromModel($rssEmail, null, 'UTC', false)->toArray(),
            UpdateDTO::fromModel($newsletterEmail, null, 'UTC', false)->toArray(),
        ];

        Livewire::test(GlobalSearch::class)
            ->set('updates', $searchUpdates)
            ->call('selectListItem', $rssEmail->id)
            ->assertDispatched('ui.stack.push', function (string $event, array $params): bool {
                $payload = $params[0] ?? [];

                return ($payload['type'] ?? null) === 'iframe'
                    && array_key_exists('originalUrl', $payload)
                    && $payload['originalUrl'] === 'https://example.com/global-search-rss';
            });

        Livewire::test(GlobalSearch::class)
            ->set('updates', $searchUpdates)
            ->call('selectListItem', $newsletterEmail->id)
            ->assertDispatched('ui.stack.push', function (string $event, array $params): bool {
                $payload = $params[0] ?? [];

                return ($payload['type'] ?? null) === 'iframe'
                    && array_key_exists('originalUrl', $payload)
                    && $payload['originalUrl'] === null;
            });
    });

    it('includes originalUrl in Topics/TopicList for RSS and null for newsletter', function () {
        $rssSource = createActiveSourceForOriginalUrl($this->user, [
            'source_type' => 'rss',
            'topic' => 'design',
        ]);
        $newsletterSource = createActiveSourceForOriginalUrl($this->user, [
            'source_type' => 'email',
            'topic' => 'design',
        ]);

        $rssEmail = ExtractedEmail::factory()->create([
            'user_id' => $this->user->id,
            'source_id' => $rssSource->id,
            'source_type' => 'rss',
            'original_url' => 'https://example.com/topic-list-rss',
            'sent_at' => now()->subMinutes(5),
        ]);

        $newsletterEmail = ExtractedEmail::factory()->create([
            'user_id' => $this->user->id,
            'source_id' => $newsletterSource->id,
            'source_type' => 'email',
            'original_url' => null,
            'sent_at' => now()->subMinutes(10),
        ]);

        Livewire::test(TopicList::class, ['topic' => 'design'])
            ->call('selectListItem', $rssEmail->id)
            ->assertDispatched('ui.stack.push', function (string $event, array $params): bool {
                $payload = $params[0] ?? [];

                return ($payload['type'] ?? null) === 'iframe'
                    && array_key_exists('originalUrl', $payload)
                    && $payload['originalUrl'] === 'https://example.com/topic-list-rss';
            });

        Livewire::test(TopicList::class, ['topic' => 'design'])
            ->call('selectListItem', $newsletterEmail->id)
            ->assertDispatched('ui.stack.push', function (string $event, array $params): bool {
                $payload = $params[0] ?? [];

                return ($payload['type'] ?? null) === 'iframe'
                    && array_key_exists('originalUrl', $payload)
                    && $payload['originalUrl'] === null;
            });
    });

    it('includes originalUrl in ViewerStackBuilder deep link for RSS and null for newsletter', function () {
        $rssSource = createActiveSourceForOriginalUrl($this->user, ['source_type' => 'rss']);
        $newsletterSource = createActiveSourceForOriginalUrl($this->user, ['source_type' => 'email']);

        $rssEmail = ExtractedEmail::factory()->create([
            'user_id' => $this->user->id,
            'source_id' => $rssSource->id,
            'source_type' => 'rss',
            'original_url' => 'https://example.com/deep-link-rss',
            'sent_at' => now()->subMinutes(5),
        ]);

        $newsletterEmail = ExtractedEmail::factory()->create([
            'user_id' => $this->user->id,
            'source_id' => $newsletterSource->id,
            'source_type' => 'email',
            'original_url' => null,
            'sent_at' => now()->subMinutes(10),
        ]);

        $buildDetailLayer = function (string $publicId): ?array {
            $request = Request::create("/updates/view/{$publicId}", 'GET');
            $route = app('router')->getRoutes()->match($request);
            $request->setRouteResolver(fn () => $route);

            $layers = app(ViewerStackBuilder::class)->buildFromRequest($request)->toArray();

            return collect($layers)->firstWhere('type', 'iframe');
        };

        $rssLayer = $buildDetailLayer($rssEmail->public_id);
        expect($rssLayer)->not->toBeNull();
        expect($rssLayer)->toHaveKey('originalUrl');
        expect($rssLayer['originalUrl'])->toBe('https://example.com/deep-link-rss');

        $newsletterLayer = $buildDetailLayer($newsletterEmail->public_id);
        expect($newsletterLayer)->not->toBeNull();
        expect($newsletterLayer)->toHaveKey('originalUrl');
        expect($newsletterLayer['originalUrl'])->toBeNull();
    });
});
