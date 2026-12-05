<?php

declare(strict_types=1);

use App\Helpers\SourceDescription;

/*
 * Real-world feed descriptions come from multiple external sources; each case reflects an observed format.
 */

it('returns nothing for an absent or blank description', function (?string $raw) {
    expect(SourceDescription::clean($raw))->toBeNull();
})->with([null, '', '   ', "\n\t  \n"]);

it('strips the markup feeds put in their own description', function () {
    expect(SourceDescription::clean('<p>Fearless cooking from a <b>tiny</b> kitchen.</p>'))
        ->toBe('Fearless cooking from a tiny kitchen.');
});

it('decodes entities rather than showing them to the reader', function () {
    expect(SourceDescription::clean('Design &amp; typography &mdash; weekly'))
        ->toBe('Design & typography — weekly');
});

it('collapses the line breaks that channel descriptions are full of', function () {
    expect(SourceDescription::clean("Tech news.\n\n   Every   weekday.\r\n"))
        ->toBe('Tech news. Every weekday.');
});

it('caps a description that would otherwise run for pages', function () {
    $cleaned = SourceDescription::clean(str_repeat('uzun ', 400));

    expect(mb_strlen((string) $cleaned))->toBeLessThanOrEqual(SourceDescription::MAX_LENGTH + 3)
        ->and($cleaned)->toEndWith('...');
});

it('leaves a description that is already clean untouched', function () {
    $text = 'Entrepreneurship, technology, social media';

    expect(SourceDescription::clean($text))->toBe($text);
});

it('returns nothing when the markup contained no words at all', function () {
    expect(SourceDescription::clean('<div><span></span></div>'))->toBeNull();
});

/*
 * Contact details are stripped before storage because descriptions are shown to followers and sent to the classifier.
 */
it('removes the e-mail addresses channel descriptions put in for business enquiries', function () {
    expect(SourceDescription::clean('Weekly design reviews. For professional inquiries, please contact: studio.hello+biz@example-mail.co.uk'))
        ->toBe('Weekly design reviews. For professional inquiries, please contact:');
});

it('removes phone numbers in the usual formats', function (string $phone) {
    expect(SourceDescription::clean("Fishing videos every week. Call {$phone} for sponsorship."))
        ->toBe('Fishing videos every week. Call for sponsorship.');
})->with([
    '+90 532 123 45 67',
    '0532 123 45 67',
    '(555) 123-4567',
    '+49 30 1234567',
]);

it('keeps the numbers that are not phone numbers', function (string $text) {
    expect(SourceDescription::clean($text))->toBe($text);
})->with([
    'Covering tech since 1990, now in our 34th year.',
    'Archive 1990-2024, updated 24/7.',
    'Top 100 tools of 2025.',
    'Episode 12.345 views',
]);

it('returns nothing when the description was only a contact address', function () {
    expect(SourceDescription::clean('  contact@example.com  '))->toBeNull();
});
