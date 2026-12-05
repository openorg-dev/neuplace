<?php

declare(strict_types=1);

use App\Services\Tagging\NewsletterPlatformPage;

/*
 * The closed platform list is a compliance requirement: for domains outside the
 * list, the local-part is a personal mailbox and must not be sent externally.
 */
it('builds the publication page for a known platform sender', function (string $sender, string $url) {
    expect((new NewsletterPlatformPage)->urlFor($sender))->toBe($url);
})->with([
    ['newsletter@substack.com', 'https://newsletter.substack.com/'],
    ['digest@mail.beehiiv.com', 'https://digest.beehiiv.com/'],
    ['Newsletter@Substack.com', 'https://newsletter.substack.com/'],
]);

it('builds nothing for a sender outside the platform list', function (?string $sender) {
    expect((new NewsletterPlatformPage)->urlFor($sender))->toBeNull();
})->with([
    'ordinary company' => 'news@example.com',
    'lookalike domain' => 'someone@substack.com.evil.example',
    'platform subdomain not on the list' => 'someone@news.substack.com',
    'personal mailbox' => 'jane.doe@gmail.com',
    'no address' => null,
]);

it('refuses a local part that is not a plain subdomain label', function (string $sender) {
    expect((new NewsletterPlatformPage)->urlFor($sender))->toBeNull();
})->with([
    'dot' => 'first.last@substack.com',
    'plus' => 'name+tag@substack.com',
    'leading hyphen' => '-name@substack.com',
    'path smuggling' => 'a/b@substack.com',
]);

it('takes only the description from the page, cleaned like every other path', function () {
    $html = '<html><head>'
        .'<meta property="og:image" content="https://cdn.example/author.jpg">'
        .'<meta property="og:description" content="Open-source news. Tips: tips@example.com">'
        .'<meta name="description" content="fallback">'
        .'</head></html>';

    expect((new NewsletterPlatformPage)->descriptionFrom($html))->toBe('Open-source news. Tips:');
});

it('falls back to the plain meta description and returns nothing without one', function () {
    $page = new NewsletterPlatformPage;

    expect($page->descriptionFrom('<meta name="description" content="Weekly notes.">'))->toBe('Weekly notes.')
        ->and($page->descriptionFrom('<html><head><meta name="description"></head></html>'))->toBeNull();
});

it('recognises a source on a platform by its resolved domain', function () {
    $page = new NewsletterPlatformPage;

    expect($page->isPlatformDomain('substack.com'))->toBeTrue()
        ->and($page->isPlatformDomain('beehiiv.com'))->toBeTrue()
        ->and($page->isPlatformDomain('kodekloud.com'))->toBeFalse()
        ->and($page->isPlatformDomain(null))->toBeFalse();
});
