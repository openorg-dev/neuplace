<?php

use App\Models\User;

function findGoogleSignInControl(string $html): ?DOMElement
{
    $dom = new DOMDocument;
    $previous = libxml_use_internal_errors(true);
    $dom->loadHTML('<?xml encoding="utf-8" ?>'.$html);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    $xpath = new DOMXPath($dom);
    $nodes = $xpath->query('//*[(self::a or self::button) and contains(normalize-space(.), "Continue with Google")]');

    if ($nodes === false || $nodes->length === 0) {
        return null;
    }

    $node = $nodes->item(0);

    return $node instanceof DOMElement ? $node : null;
}

function elementHasCssClass(DOMElement $element, string $class): bool
{
    $classes = preg_split('/\s+/', trim($element->getAttribute('class'))) ?: [];

    return in_array($class, $classes, true);
}

it('shows the first-run welcome state with an enabled content-sized Google link on a fresh install', function () {
    config([
        'neuplace.ce.allowed_emails' => ['owner@example.com'],
        'neuplace.ce.owner_email' => 'owner@example.com',
    ]);

    expect(User::count())->toBe(0);

    $response = $this->get(route('login'))
        ->assertOk()
        ->assertSee('Welcome to Neuplace')
        ->assertSee('Your self-hosted instance is ready. Sign in with Google to get started.')
        ->assertSee('Continue with Google')
        ->assertDontSee('Welcome back')
        ->assertDontSee('Setup incomplete')
        ->assertDontSee('No allowed email addresses are configured yet.');

    $button = findGoogleSignInControl($response->getContent());

    expect($button)->not->toBeNull()
        ->and($button->tagName)->toBe('a')
        ->and($button->getAttribute('href'))->toBe(route('google.login'))
        ->and($button->hasAttribute('disabled'))->toBeFalse()
        ->and(elementHasCssClass($button, 'w-full'))->toBeFalse();
});

it('transitions from first-run welcome to normal login once a user exists', function () {
    config([
        'neuplace.ce.allowed_emails' => ['owner@example.com'],
        'neuplace.ce.owner_email' => 'owner@example.com',
    ]);

    $this->get(route('login'))
        ->assertOk()
        ->assertSee('Welcome to Neuplace')
        ->assertDontSee('Welcome back');

    User::factory()->create(['email' => 'owner@example.com']);

    $response = $this->get(route('login'))
        ->assertOk()
        ->assertSee('Welcome back')
        ->assertSee('Continue with Google')
        ->assertDontSee('Welcome to Neuplace')
        ->assertDontSee('Your self-hosted instance is ready. Sign in with Google to get started.')
        ->assertDontSee('Setup incomplete');

    $button = findGoogleSignInControl($response->getContent());

    expect($button)->not->toBeNull()
        ->and($button->tagName)->toBe('a')
        ->and($button->getAttribute('href'))->toBe(route('google.login'))
        ->and($button->hasAttribute('disabled'))->toBeFalse()
        ->and(elementHasCssClass($button, 'w-full'))->toBeFalse();
});

it('shows the setup incomplete state with a disabled Google button and no oauth href when allowlist is empty and no users exist', function () {
    config([
        'neuplace.ce.allowed_emails' => [],
        'neuplace.ce.owner_email' => null,
    ]);

    expect(User::count())->toBe(0);

    $response = $this->get(route('login'))
        ->assertOk()
        ->assertSee('Setup incomplete')
        ->assertSee('No allowed email addresses are configured yet.')
        ->assertSee('Add CE_ALLOWED_EMAILS to your .env file (the first address becomes the owner), then restart the container.')
        ->assertSee('CE_ALLOWED_EMAILS=you@example.com')
        ->assertSee('Continue with Google')
        ->assertDontSee('Welcome to Neuplace')
        ->assertDontSee('Welcome back');

    $html = $response->getContent();
    $button = findGoogleSignInControl($html);

    expect($html)->not->toContain(route('google.login'))
        ->and($button)->not->toBeNull()
        ->and($button->hasAttribute('disabled'))->toBeTrue()
        ->and($button->hasAttribute('href'))->toBeFalse()
        ->and(elementHasCssClass($button, 'w-full'))->toBeFalse();

    // Configuring CE_ALLOWED_EMAILS transitions from C to A on the same URL
    config([
        'neuplace.ce.allowed_emails' => ['owner@example.com'],
        'neuplace.ce.owner_email' => 'owner@example.com',
    ]);

    $this->get(route('login'))
        ->assertOk()
        ->assertSee('Welcome to Neuplace')
        ->assertDontSee('Setup incomplete');
});

it('shows normal login when allowlist is empty but users already exist', function () {
    config([
        'neuplace.ce.allowed_emails' => [],
        'neuplace.ce.owner_email' => null,
    ]);

    User::factory()->create();

    $response = $this->get(route('login'))
        ->assertOk()
        ->assertSee('Welcome back')
        ->assertSee('Continue with Google')
        ->assertDontSee('Setup incomplete')
        ->assertDontSee('No allowed email addresses are configured yet.')
        ->assertDontSee('CE_ALLOWED_EMAILS=you@example.com')
        ->assertDontSee('Welcome to Neuplace');

    $button = findGoogleSignInControl($response->getContent());

    expect($button)->not->toBeNull()
        ->and($button->tagName)->toBe('a')
        ->and($button->getAttribute('href'))->toBe(route('google.login'))
        ->and($button->hasAttribute('disabled'))->toBeFalse()
        ->and(elementHasCssClass($button, 'w-full'))->toBeFalse();
});

it('redirects guests hitting / to the login page in the matching state', function () {
    // State A: no users + allowlist configured
    config([
        'neuplace.ce.allowed_emails' => ['owner@example.com'],
        'neuplace.ce.owner_email' => 'owner@example.com',
    ]);

    $this->get('/')->assertRedirect(route('login'));

    $this->followingRedirects()
        ->get('/')
        ->assertOk()
        ->assertSee('Welcome to Neuplace')
        ->assertSee('Your self-hosted instance is ready. Sign in with Google to get started.')
        ->assertDontSee('Welcome back');

    // State C: no users + empty allowlist
    config([
        'neuplace.ce.allowed_emails' => [],
        'neuplace.ce.owner_email' => null,
    ]);

    $stateCResponse = $this->followingRedirects()
        ->get('/')
        ->assertOk()
        ->assertSee('Setup incomplete')
        ->assertSee('CE_ALLOWED_EMAILS=you@example.com')
        ->assertDontSee('Welcome to Neuplace');

    expect($stateCResponse->getContent())->not->toContain(route('google.login'));

    // State B: user exists
    User::factory()->create(['email' => 'owner@example.com']);

    $this->followingRedirects()
        ->get('/')
        ->assertOk()
        ->assertSee('Welcome back')
        ->assertDontSee('Welcome to Neuplace')
        ->assertDontSee('Setup incomplete');
});

it('returns to the first-run welcome state after all users are deleted', function () {
    config([
        'neuplace.ce.allowed_emails' => ['owner@example.com'],
        'neuplace.ce.owner_email' => 'owner@example.com',
    ]);

    // Starts in A
    $this->get(route('login'))
        ->assertOk()
        ->assertSee('Welcome to Neuplace');

    // Creating users moves to B
    $first = User::factory()->create(['email' => 'owner@example.com']);
    $second = User::factory()->create(['email' => 'member@example.com']);

    $this->get(route('login'))
        ->assertOk()
        ->assertSee('Welcome back')
        ->assertDontSee('Welcome to Neuplace');

    // Deleting only one user keeps B
    $second->delete();

    $this->get(route('login'))
        ->assertOk()
        ->assertSee('Welcome back')
        ->assertDontSee('Welcome to Neuplace');

    // Deleting the last user returns to A
    $first->delete();

    $response = $this->get(route('login'))
        ->assertOk()
        ->assertSee('Welcome to Neuplace')
        ->assertSee('Your self-hosted instance is ready. Sign in with Google to get started.')
        ->assertDontSee('Welcome back');

    $button = findGoogleSignInControl($response->getContent());

    expect($button)->not->toBeNull()
        ->and($button->tagName)->toBe('a')
        ->and($button->getAttribute('href'))->toBe(route('google.login'))
        ->and($button->hasAttribute('disabled'))->toBeFalse()
        ->and(elementHasCssClass($button, 'w-full'))->toBeFalse();
});
