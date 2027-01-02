<?php

use App\Enums\SourceOrigin;
use App\Models\ExtractedEmail;
use App\Models\McpToken;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->owner = User::factory()->create(['preferences' => ['auto_tagging' => true]]);
    allowCeUser($this->owner);

    $this->shapeSource = function (array $attributes = []): Source {
        $source = Source::factory()->create(['topic' => 'ai_data_science', 'source_type' => 'rss', ...$attributes]);
        UserSourceSetting::factory()->create(['user_id' => $this->owner->id, 'source_id' => $source->id, 'status' => 'active']);

        return $source;
    };

    $this->shapeItem = fn (Source $source, array $attributes = []): ExtractedEmail => ExtractedEmail::factory()->create([
        'user_id' => $this->owner->id,
        'source_id' => $source->id,
        'source_type' => $source->source_type,
        'summary' => null,
        'body' => null,
        'original_url' => 'https://example.com/post',
        ...$attributes,
    ]);

    $plain = 'np_mcp_'.Str::random(40);
    McpToken::forceCreate([
        'user_id' => $this->owner->id,
        'name' => 'Shape Token',
        'token_hash' => hash('sha256', $plain),
        'last_four' => substr($plain, -4),
        'collections' => ['ai_data_science'],
        'gmail_consented_at' => now(),
        'expires_at' => now()->addDays(90),
    ]);

    $this->callTool = function (string $name, array $arguments) use ($plain): array {
        $response = $this->withToken($plain)->postJson('/mcp', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/call',
            'params' => ['name' => $name, 'arguments' => $arguments],
        ])->assertOk()->assertJsonPath('result.isError', false);

        return json_decode($response->json('result.content.0.text'), true);
    };
});

it('names the type of every item in all three item tools', function () {
    $feed = ($this->shapeSource)();
    $channel = ($this->shapeSource)(['origin' => SourceOrigin::YouTube]);
    $mail = ($this->shapeSource)(['source_type' => 'email']);

    $expected = [
        ($this->shapeItem)($feed, ['subject' => 'TypeProbe post'])->public_id => 'feed',
        ($this->shapeItem)($feed, ['subject' => 'TypeProbe no address', 'original_url' => null])->public_id => 'feed',
        ($this->shapeItem)($feed, ['subject' => 'TypeProbe lookalike', 'original_url' => 'https://notyoutube.com/watch?v=1'])->public_id => 'feed',
        ($this->shapeItem)($feed, ['subject' => 'TypeProbe path', 'original_url' => 'https://example.com/youtube.com'])->public_id => 'feed',
        // A channel feed added by hand has no YouTube origin.
        ($this->shapeItem)($feed, ['subject' => 'TypeProbe by hand', 'original_url' => 'https://www.youtube.com/watch?v=1'])->public_id => 'youtube',
        ($this->shapeItem)($feed, ['subject' => 'TypeProbe short', 'original_url' => 'https://youtu.be/1'])->public_id => 'youtube',
        ($this->shapeItem)($channel, ['subject' => 'TypeProbe channel', 'original_url' => null])->public_id => 'youtube',
        // An email that links to YouTube is still an email, and its address stays hidden.
        ($this->shapeItem)($mail, ['subject' => 'TypeProbe mail', 'original_url' => 'https://www.youtube.com/watch?v=2'])->public_id => 'gmail',
    ];

    $latest = collect(($this->callTool)('latest_items', ['collection' => 'ai_data_science'])['items']);
    $found = collect(($this->callTool)('search', ['query' => 'TypeProbe'])['items']);

    expect($latest->pluck('type', 'id')->all())->toEqualCanonicalizing($expected)
        ->and($found->pluck('type', 'id')->all())->toEqualCanonicalizing($expected);

    foreach ($expected as $id => $type) {
        $item = ($this->callTool)('get_item', ['id' => $id]);
        expect($item['type'])->toBe($type)
            ->and($latest->firstWhere('id', $id)['type'])->toBe($type)
            ->and($found->firstWhere('id', $id)['type'])->toBe($type);

        if ($type === 'gmail') {
            expect($item['url'])->toBeNull()->and($item['content'])->toBeNull();
        }
    }
});

it('says whether latest_items left older items out', function () {
    $source = ($this->shapeSource)();

    expect(($this->callTool)('latest_items', ['collection' => 'ai_data_science']))->toBe(['items' => [], 'has_more' => false]);

    $ids = collect(range(1, 3))
        ->map(fn (int $i) => ($this->shapeItem)($source, ['sent_at' => now()->subHours($i)])->public_id);

    $call = fn (array $arguments) => ($this->callTool)('latest_items', ['collection' => 'ai_data_science', ...$arguments]);

    $cut = $call(['limit' => 2]);
    expect(array_column($cut['items'], 'id'))->toBe($ids->take(2)->all())
        ->and($cut['has_more'])->toBeTrue();

    $exact = $call(['limit' => 3]);
    expect(array_column($exact['items'], 'id'))->toBe($ids->all())
        ->and($exact['has_more'])->toBeFalse()
        ->and($call(['limit' => 4])['has_more'])->toBeFalse();

    // Items outside the asked period are not "more".
    $since = $call(['limit' => 2, 'since' => now()->subMinutes(150)->toIso8601String()]);
    expect($since['items'])->toHaveCount(2)
        ->and($since['has_more'])->toBeFalse();
});

it('says whether search left matches out, in titles, in texts and in both', function () {
    $source = ($this->shapeSource)();
    $title = fn (string $word, int $hours) => ($this->shapeItem)($source, ['subject' => $word, 'sent_at' => now()->subHours($hours)])->public_id;
    $body = fn (string $word, int $hours) => ($this->shapeItem)($source, ['subject' => 'Other', 'body' => "<p>{$word}</p>", 'sent_at' => now()->subHours($hours)])->public_id;
    $call = fn (string $query, int $limit) => ($this->callTool)('search', ['query' => $query, 'limit' => $limit]);

    $sets = [
        'TitleProbe' => [$title('TitleProbe', 1), $title('TitleProbe', 2), $title('TitleProbe', 3)],
        'BodyProbe' => [$body('BodyProbe', 1), $body('BodyProbe', 2), $body('BodyProbe', 3)],
        'MixedProbe' => [$title('MixedProbe', 1), $body('MixedProbe', 2), $title('MixedProbe', 3)],
    ];

    foreach ($sets as $query => $ids) {
        $cut = $call($query, 2);
        expect(array_column($cut['items'], 'id'))->toBe(array_slice($ids, 0, 2))
            ->and($cut['has_more'])->toBeTrue();

        $exact = $call($query, 3);
        expect(array_column($exact['items'], 'id'))->toBe($ids)
            ->and($exact['has_more'])->toBeFalse();
    }

    expect($call('NothingLikeThis', 5))->toBe(['items' => [], 'has_more' => false]);
});

it('says there may be more when the search stops at its 500 texts', function () {
    $source = ($this->shapeSource)();
    $template = ($this->shapeItem)($source, [
        'subject' => 'Decoy',
        'body' => '<div data-marker="CapProbe">Nothing here</div>',
        'sent_at' => now()->subHour(),
    ])->getAttributes();
    unset($template['id']);

    $uniqueColumns = collect(Schema::getIndexes('extracted_emails'))->where('unique', true)->pluck('columns')->flatten()->unique();
    $copies = fn (int $count) => collect(range(1, $count))->map(function () use ($template, $uniqueColumns) {
        foreach ($uniqueColumns->intersect(array_keys($template))->diff(['user_id', 'source_id']) as $column) {
            $template[$column] = strlen((string) $template[$column]) === 26 ? (string) Str::ulid() : Str::random(20);
        }

        return $template;
    })->chunk(50)->each(fn ($rows) => DB::table('extracted_emails')->insert($rows->values()->all()));

    $copies(499);
    expect(($this->callTool)('search', ['query' => 'CapProbe']))->toBe(['items' => [], 'has_more' => false]);

    $copies(1);
    expect(($this->callTool)('search', ['query' => 'CapProbe']))->toBe(['items' => [], 'has_more' => true]);
});
