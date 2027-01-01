<?php

use App\Livewire\Settings\McpTokenForm;
use App\Livewire\Settings\McpTokens;
use App\Mcp\McpItemQuery;
use App\Models\ExtractedEmail;
use App\Models\McpToken;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use App\Services\UserSourceSettingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Livewire\Livewire;

function gmailIssueToken(User $user, array $collections = ['ai_data_science'], array $overrides = []): array
{
    $plainText = 'np_mcp_'.Str::random(40);

    $token = McpToken::forceCreate(array_merge([
        'user_id' => $user->id,
        'name' => 'Gmail Test Token',
        'token_hash' => hash('sha256', $plainText),
        'last_four' => substr($plainText, -4),
        'collections' => $collections,
        'expires_at' => now()->addDays(90),
    ], $overrides));

    return [$plainText, $token];
}

function gmailRpc(string $plainToken, string $method, array $params = [], int $id = 1)
{
    return test()->withToken($plainToken)->postJson('/mcp', [
        'jsonrpc' => '2.0',
        'id' => $id,
        'method' => $method,
        'params' => $params === [] ? (object) [] : $params,
    ]);
}

function gmailToolText($response): string
{
    $content = $response->json('result.content');
    expect($content)->toBeArray()->not->toBeEmpty();

    return collect($content)->pluck('text')->implode("\n");
}

function gmailCallTool(string $plainToken, string $name, array $arguments = []): array
{
    $response = gmailRpc($plainToken, 'tools/call', [
        'name' => $name,
        'arguments' => $arguments === [] ? (object) [] : $arguments,
    ])->assertOk()->assertJsonPath('result.isError', false);

    return json_decode(gmailToolText($response), true);
}

function gmailCallToolError(string $plainToken, string $name, array $arguments = []): string
{
    $response = gmailRpc($plainToken, 'tools/call', [
        'name' => $name,
        'arguments' => $arguments === [] ? (object) [] : $arguments,
    ])->assertOk()->assertJsonPath('result.isError', true);

    return gmailToolText($response);
}

it('hides all Gmail items everywhere when Gmail is off while keeping RSS items visible', function () {
    $user = User::factory()->create(['preferences' => ['auto_tagging' => true]]);
    allowCeUser($user);

    $rssSource = Source::factory()->create(['topic' => 'ai_data_science', 'source_type' => 'rss', 'source_name' => 'RSS Feed']);
    $emailSource = Source::factory()->create(['topic' => 'ai_data_science', 'source_type' => 'email', 'source_name' => 'Mail Source']);
    UserSourceSetting::factory()->create(['user_id' => $user->id, 'source_id' => $rssSource->id, 'status' => 'active', 'watchlist_type' => 'priority']);
    UserSourceSetting::factory()->create(['user_id' => $user->id, 'source_id' => $emailSource->id, 'status' => 'active', 'watchlist_type' => 'priority']);
    app(UserSourceSettingService::class)->toggleFavorite($user->id, $rssSource->id);
    app(UserSourceSettingService::class)->toggleFavorite($user->id, $emailSource->id);

    $rssItem = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $rssSource->id,
        'source_type' => 'rss',
        'subject' => 'GmailOffProbe RSS Item',
        'saved_at' => now()->subMinute(),
        'sent_at' => now()->subHour(),
    ]);
    $emailOnEmailSource = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $emailSource->id,
        'source_type' => 'email',
        'subject' => 'GmailOffProbe Email On Email',
        'saved_at' => now()->subMinute(),
        'sent_at' => now()->subHour(),
    ]);
    $emailOnRssSource = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $rssSource->id,
        'source_type' => 'email',
        'subject' => 'GmailOffProbe Email On RSS',
        'saved_at' => now()->subMinute(),
        'sent_at' => now()->subHour(),
    ]);
    $rssOnEmailSource = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $emailSource->id,
        'source_type' => 'rss',
        'subject' => 'GmailOffProbe RSS On Email',
        'saved_at' => now()->subMinute(),
        'sent_at' => now()->subHour(),
    ]);

    [$plain] = gmailIssueToken($user, ['favorites', 'watchlist', 'saved', 'all', 'ai_data_science']);

    $collections = gmailCallTool($plain, 'list_collections');
    expect($collections['gmail_included'])->toBeFalse();

    foreach ($collections['collections'] as $col) {
        expect($col['item_count_30d'])->toBe(1)
            ->and($col['item_count_total'])->toBe(1);
    }

    foreach (['favorites', 'watchlist', 'saved', 'all', 'ai_data_science'] as $collection) {
        $ids = collect(gmailCallTool($plain, 'latest_items', ['collection' => $collection])['items'])->pluck('id')->all();
        expect($ids)->toBe([$rssItem->public_id]);
    }

    $searchIds = collect(gmailCallTool($plain, 'search', ['query' => 'GmailOffProbe'])['items'])->pluck('id')->all();
    expect($searchIds)->toBe([$rssItem->public_id]);

    $unknownError = gmailCallToolError($plain, 'get_item', ['id' => 'nonexistent-item-xyz']);
    foreach ([$emailOnEmailSource, $emailOnRssSource, $rssOnEmailSource] as $hiddenItem) {
        expect(gmailCallToolError($plain, 'get_item', ['id' => $hiddenItem->public_id]))->toBe($unknownError);
    }

    expect(gmailCallTool($plain, 'get_item', ['id' => $rssItem->public_id])['title'])->toBe('GmailOffProbe RSS Item');
});

it('shares only title and masked sender domain for Gmail items when Gmail is on, never text, url, or email address', function () {
    $user = User::factory()->create(['preferences' => ['auto_tagging' => true]]);
    allowCeUser($user);

    $addressSource = Source::factory()->create([
        'topic' => 'ai_data_science',
        'source_type' => 'email',
        'source_name' => 'news@example.com',
    ]);
    $customAddressSource = Source::factory()->create([
        'topic' => 'ai_data_science',
        'source_type' => 'email',
        'source_name' => 'Original Source',
    ]);
    UserSourceSetting::factory()->create(['user_id' => $user->id, 'source_id' => $addressSource->id, 'status' => 'active']);
    UserSourceSetting::factory()->create([
        'user_id' => $user->id,
        'source_id' => $customAddressSource->id,
        'status' => 'active',
        'custom_name' => 'digest@sub.example.org',
    ]);

    $mail = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $addressSource->id,
        'source_type' => 'email',
        'subject' => 'GmailOnProbe Weekly Digest',
        'summary' => 'SecretSummaryOnlyNeedle',
        'body' => '<p>SecretBodyOnlyNeedle</p>',
        'original_url' => 'https://example.com/private-email-link',
        'sent_at' => now()->subMinute(),
    ]);
    $customMail = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $customAddressSource->id,
        'source_type' => 'email',
        'subject' => 'GmailOnProbe Custom Sender',
        'summary' => 'AnotherSummaryNeedle',
        'body' => '<p>AnotherBodyNeedle</p>',
        'original_url' => 'https://sub.example.org/item',
        'sent_at' => now()->subMinutes(2),
    ]);

    [$plain] = gmailIssueToken($user, ['ai_data_science'], ['gmail_consented_at' => now()]);

    $collections = gmailCallTool($plain, 'list_collections');
    expect($collections['gmail_included'])->toBeTrue();

    $latest = gmailCallTool($plain, 'latest_items', ['collection' => 'ai_data_science'])['items'];
    expect($latest)->toHaveCount(2);

    $first = collect($latest)->firstWhere('id', $mail->public_id);
    $second = collect($latest)->firstWhere('id', $customMail->public_id);

    expect($first['title'])->toBe('GmailOnProbe Weekly Digest')
        ->and($first['source'])->toBe('example.com')
        ->and($first['has_content'])->toBeFalse()
        ->and($first['url'])->toBeNull()
        ->and($second['source'])->toBe('sub.example.org');

    $rawLatest = json_encode($latest);
    expect($rawLatest)->not->toContain('news@example.com')
        ->and($rawLatest)->not->toContain('digest@sub.example.org');

    $item = gmailCallTool($plain, 'get_item', ['id' => $mail->public_id]);
    expect($item['title'])->toBe('GmailOnProbe Weekly Digest')
        ->and($item['source'])->toBe('example.com')
        ->and($item['content'])->toBeNull()
        ->and($item['url'])->toBeNull()
        ->and(json_encode($item))->not->toContain('news@example.com');

    expect(collect(gmailCallTool($plain, 'search', ['query' => 'GmailOnProbe'])['items'])->pluck('id')->all())
        ->toEqualCanonicalizing([$mail->public_id, $customMail->public_id]);
    expect(gmailCallTool($plain, 'search', ['query' => 'SecretSummaryOnlyNeedle'])['items'])->toBe([])
        ->and(gmailCallTool($plain, 'search', ['query' => 'SecretBodyOnlyNeedle'])['items'])->toBe([]);
});

it('completes the Gmail consent and edit journey in Livewire settings without changing secret or expiry', function () {
    $user = User::factory()->create();
    allowCeUser($user);
    $this->actingAs($user);

    $emailSource = Source::factory()->create(['source_type' => 'email', 'source_name' => 'Mail News']);
    UserSourceSetting::factory()->create(['user_id' => $user->id, 'source_id' => $emailSource->id, 'status' => 'active']);
    app(UserSourceSettingService::class)->toggleFavorite($user->id, $emailSource->id);
    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $emailSource->id,
        'source_type' => 'email',
        'subject' => 'Journey Gmail Item',
        'sent_at' => now()->subHour(),
    ]);

    // 1. Create without Gmail -> null consent, no badge.
    Livewire::test(McpTokenForm::class)
        ->set('name', 'No Gmail')
        ->set('selectedCollections', ['favorites'])
        ->call('saveToken')
        ->assertHasNoErrors();

    expect(Livewire::test(McpTokens::class)->html())->not->toMatch('/<[^>]*>\s*Gmail\s*<\//')
        ->and(McpToken::where('name', 'No Gmail')->value('gmail_consented_at'))->toBeNull();

    // 2. Tick Gmail without consent -> validation error, no token created.
    $countBefore = McpToken::count();
    $component = Livewire::test(McpTokenForm::class)
        ->set('name', 'With Gmail')
        ->set('selectedCollections', ['favorites'])
        ->set('includeGmail', true)
        ->set('gmailConsent', false)
        ->call('saveToken')
        ->assertHasErrors(['gmailConsent']);

    expect(McpToken::count())->toBe($countBefore);

    // 3. Tick consent -> created with timestamp and Gmail badge.
    $component->set('gmailConsent', true)
        ->call('saveToken')
        ->assertHasNoErrors();

    expect(Livewire::test(McpTokens::class)->html())->toMatch('/<[^>]*>\s*Gmail\s*<\//');

    expect(preg_match('/np_mcp_[A-Za-z0-9]{40}/', $component->html(), $matches))->toBe(1);
    $secret = $matches[0];

    $token = McpToken::where('name', 'With Gmail')->firstOrFail();
    $originalTimestamp = $token->gmail_consented_at;
    $originalHash = $token->token_hash;
    $originalExpiry = $token->expires_at?->toIso8601String();

    expect($originalTimestamp)->not->toBeNull();
    expect(gmailCallTool($secret, 'list_collections')['gmail_included'])->toBeTrue();

    // 4. Edit without changes -> keeps original timestamp, hash, and expiry.
    Livewire::test(McpTokenForm::class, ['tokenId' => $token->id])
        ->assertSet('includeGmail', true)
        ->assertSet('gmailConsent', true)
        ->call('saveToken')
        ->assertHasNoErrors();

    expect($token->fresh()->gmail_consented_at?->toIso8601String())->toBe($originalTimestamp->toIso8601String())
        ->and($token->fresh()->token_hash)->toBe($originalHash)
        ->and($token->fresh()->expires_at?->toIso8601String())->toBe($originalExpiry);

    // 5. Turn off -> null, and next MCP call no longer shows Gmail.
    Livewire::test(McpTokenForm::class, ['tokenId' => $token->id])
        ->set('includeGmail', false)
        ->assertSet('gmailConsent', false)
        ->call('saveToken')
        ->assertHasNoErrors();

    expect($token->fresh()->gmail_consented_at)->toBeNull()
        ->and($token->fresh()->token_hash)->toBe($originalHash)
        ->and($token->fresh()->expires_at?->toIso8601String())->toBe($originalExpiry)
        ->and(gmailCallTool($secret, 'list_collections')['gmail_included'])->toBeFalse();

    // 6. Turn on again -> consent asked again, then new timestamp and MCP call shows Gmail.
    $this->travel(5)->seconds();

    $reEnableForm = Livewire::test(McpTokenForm::class, ['tokenId' => $token->id])
        ->assertSet('includeGmail', false)
        ->assertSet('gmailConsent', false)
        ->set('includeGmail', true)
        ->call('saveToken')
        ->assertHasErrors(['gmailConsent']);

    $reEnableForm->set('gmailConsent', true)
        ->call('saveToken')
        ->assertHasNoErrors();

    expect($token->fresh()->gmail_consented_at)->not->toBeNull()
        ->and($token->fresh()->gmail_consented_at?->toIso8601String())->not->toBe($originalTimestamp->toIso8601String())
        ->and($token->fresh()->token_hash)->toBe($originalHash)
        ->and($token->fresh()->expires_at?->toIso8601String())->toBe($originalExpiry)
        ->and(gmailCallTool($secret, 'list_collections')['gmail_included'])->toBeTrue();

    // 7. Cancelled edit then "Create token" -> nothing carried over.
    Livewire::test(McpTokenForm::class, ['tokenId' => $token->id])
        ->assertSet('includeGmail', true)
        ->assertSet('gmailConsent', true)
        ->set('includeGmail', true)
        ->set('gmailConsent', false)
        ->call('saveToken')
        ->assertHasErrors(['gmailConsent']);

    Livewire::test(McpTokenForm::class)
        ->assertSet('includeGmail', false)
        ->assertSet('gmailConsent', false)
        ->assertHasNoErrors();
});

it('shows the consent checkbox text only while includeGmail is ticked (on, off, on)', function () {
    $user = User::factory()->create();
    allowCeUser($user);
    $this->actingAs($user);

    Livewire::test(McpTokenForm::class)
        ->assertDontSee('I agree to share these with my assistant')
        ->set('includeGmail', true)
        ->assertSee('I agree to share these with my assistant')
        ->set('includeGmail', false)
        ->assertDontSee('I agree to share these with my assistant')
        ->assertSet('gmailConsent', false)
        ->set('includeGmail', true)
        ->assertSee('I agree to share these with my assistant');
});

it('shows the plain-http warning only for non-localhost http addresses', function () {
    $user = User::factory()->create();
    allowCeUser($user);
    $this->actingAs($user);

    $warning = 'This address is not encrypted. Use HTTPS when you connect from another device.';
    $path = route('settings.viewer', ['page' => 'system'], false);

    $this->get('http://neuplace.example.com'.$path)
        ->assertOk()
        ->assertSee($warning);

    foreach ([
        'http://localhost'.$path,
        'http://127.0.0.1'.$path,
        'http://[::1]'.$path,
        'https://neuplace.example.com'.$path,
    ] as $safeUrl) {
        $this->get($safeUrl)
            ->assertOk()
            ->assertDontSee($warning);
    }
});

it('migrates old include_email_text tokens to null gmail_consented_at while keeping collections and supports down and up again', function () {
    $user = User::factory()->create();
    $migration = require database_path('migrations/2027_01_01_000003_replace_email_text_with_gmail_consent_in_mcp_tokens_table.php');

    $migration->down();

    expect(Schema::hasColumn('mcp_tokens', 'include_email_text'))->toBeTrue()
        ->and(Schema::hasColumn('mcp_tokens', 'gmail_consented_at'))->toBeFalse();

    $tokenId = DB::table('mcp_tokens')->insertGetId([
        'user_id' => $user->id,
        'name' => 'Legacy Email Text Token',
        'token_hash' => hash('sha256', 'np_mcp_'.Str::random(40)),
        'last_four' => '1234',
        'collections' => json_encode(['favorites', 'ai_data_science']),
        'include_email_text' => true,
        'expires_at' => now()->addDays(90),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $migration->up();

    expect(Schema::hasColumn('mcp_tokens', 'include_email_text'))->toBeFalse()
        ->and(Schema::hasColumn('mcp_tokens', 'gmail_consented_at'))->toBeTrue();

    $migrated = McpToken::findOrFail($tokenId);
    expect($migrated->gmail_consented_at)->toBeNull()
        ->and($migrated->collections)->toBe(['favorites', 'ai_data_science']);

    $migration->down();
    expect(Schema::hasColumn('mcp_tokens', 'include_email_text'))->toBeTrue()
        ->and(Schema::hasColumn('mcp_tokens', 'gmail_consented_at'))->toBeFalse();

    $migration->up();
    expect(Schema::hasColumn('mcp_tokens', 'include_email_text'))->toBeFalse()
        ->and(Schema::hasColumn('mcp_tokens', 'gmail_consented_at'))->toBeTrue();
});

it('reduces every email address in a Gmail title or sender name to its domain and leaves other text and rss items alone', function (string $raw, string $expected) {
    $mail = new ExtractedEmail(['subject' => $raw]);
    $mail->source_type = 'email';
    $mail->setRelation('source', (new Source(['source_name' => $raw]))->setRelation('userSettings', collect()));

    $feedItem = new ExtractedEmail(['subject' => $raw]);
    $feedItem->source_type = 'rss';
    $feedItem->setRelation('source', null);

    expect(McpItemQuery::itemTitle($mail))->toBe($expected)
        ->and(McpItemQuery::itemSource($mail))->toBe($expected)
        ->and(McpItemQuery::itemTitle($feedItem))->toBe(McpItemQuery::sanitizeText($raw, 300, true));
})->with([
    ['news@example.com', 'example.com'],
    ['Jane jane.doe+x@mail.example.com', 'Jane mail.example.com'],
    ['Invoice for jane@example.com and joe@example.org', 'Invoice for example.com and example.org'],
    ['Jane (jane@example.com)', 'Jane (example.com)'],
    ['renée@éxample.com', 'éxample.com'],
    ['jane＠example.com', 'example.com'],
    ['jane&#64;example.com', 'example.com'],
    ['"jane doe"@example.com', 'example.com'],
    ['Jane @ Example', 'Jane @ Example'],
    ['Follow @example.com today', 'Follow @example.com today'],
]);

it('asks for consent again when Gmail was turned off elsewhere while the edit form was open', function () {
    $user = User::factory()->create();
    allowCeUser($user);
    $this->actingAs($user);
    [, $token] = gmailIssueToken($user, ['favorites'], ['gmail_consented_at' => now()->subDay()]);

    $staleTab = Livewire::test(McpTokenForm::class, ['tokenId' => $token->id])->assertSet('gmailConsent', true);
    $token->update(['gmail_consented_at' => null]);

    $staleTab->call('saveToken')->assertHasErrors(['gmailConsent'])->assertSet('gmailConsent', false);
    expect($token->fresh()->gmail_consented_at)->toBeNull();

    $staleTab->set('gmailConsent', true)->call('saveToken')->assertHasNoErrors();
    expect($token->fresh()->gmail_consented_at)->not->toBeNull();
});

it('keeps a saved rss item without a source visible while Gmail is off', function () {
    $user = User::factory()->create();
    allowCeUser($user);
    $item = ExtractedEmail::factory()->create(['user_id' => $user->id, 'source_id' => null, 'source_type' => 'rss', 'saved_at' => now(), 'sent_at' => now()->subHour()]);
    [$plain] = gmailIssueToken($user, ['saved']);

    expect(collect(gmailCallTool($plain, 'latest_items', ['collection' => 'saved'])['items'])->pluck('id')->all())->toBe([$item->public_id]);
});
