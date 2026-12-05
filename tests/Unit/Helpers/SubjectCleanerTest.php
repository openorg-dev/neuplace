<?php

use App\Helpers\SubjectCleaner;

it('removes decorative emoji at the start and end', function (string $subject, string $expected) {
    expect(SubjectCleaner::clean($subject))->toBe($expected);
})->with([
    'emoji with variation selector' => ["🌦️ Tera Holding'e operasyon", "Tera Holding'e operasyon"],
    'plain emoji' => ['🚀 Introducing Gemini 3.8 Flash', 'Introducing Gemini 3.8 Flash'],
    'bmp symbol' => ['⚡ React Native is out at Shopify', 'React Native is out at Shopify'],
    'zwj sequence' => ['👩‍💻 Weekly dev notes', 'Weekly dev notes'],
    'skin tone' => ['👋🏽 Welcome aboard', 'Welcome aboard'],
    'flag' => ['🇺🇸 Election results', 'Election results'],
    'several leading' => ['🔥🔥 Big deals', 'Big deals'],
    'trailing' => ['Great type deals 💫', 'Great type deals'],
]);

it('keeps emoji inside the sentence', function () {
    expect(SubjectCleaner::clean('Yeni sezonda 🎬 33 dizi'))->toBe('Yeni sezonda 🎬 33 dizi');
});

it('keeps trademark and copyright signs', function () {
    expect(SubjectCleaner::clean('Meet Acme™'))->toBe('Meet Acme™')
        ->and(SubjectCleaner::clean('© 2026 Annual report'))->toBe('© 2026 Annual report');
});

it('removes reply and forward prefixes, also mixed with emoji', function (string $subject, string $expected) {
    expect(SubjectCleaner::clean($subject))->toBe($expected);
})->with([
    'repeated prefixes' => ['Re: Fwd: Plan', 'Plan'],
    'turkish' => ['Ynt: Toplantı', 'Toplantı'],
    'turkish uppercase dotted' => ['İLT: Toplantı', 'Toplantı'],
    'prefix then emoji' => ['Re: 🔥 Launch', 'Launch'],
    'emoji then prefix' => ['🔥 Fwd: Launch', 'Launch'],
]);

it('leaves normal subjects and emoji-only subjects alone', function () {
    expect(SubjectCleaner::clean('Weekly digest'))->toBe('Weekly digest')
        ->and(SubjectCleaner::clean('🎉'))->toBe('🎉')
        ->and(SubjectCleaner::clean(null))->toBeNull();
});
