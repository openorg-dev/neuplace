<?php

use App\Support\SsrfGuard;

/*
 * IP-literal URLs exercise the guard without touching DNS, so these are
 * deterministic. They lock in the bypasses fixed in fix/ssrf-icon-fetch-hardening:
 * IPv6 blindness, missing CGNAT block, scheme/port gaps.
 */

it('blocks private and reserved IPv4 targets', function (string $url) {
    expect(SsrfGuard::validateUrl($url))->toBeFalse();
})->with([
    'loopback' => ['http://127.0.0.1/'],
    'private 10' => ['http://10.0.0.5/'],
    'private 172' => ['http://172.16.0.1/'],
    'private 192' => ['http://192.168.1.1/'],
    'link-local' => ['http://169.254.169.254/'], // cloud metadata
    'zero network' => ['http://0.0.0.0/'],
]);

it('blocks CGNAT shared address space', function () {
    expect(SsrfGuard::validateUrl('http://100.64.0.1/'))->toBeFalse();
});

it('blocks internal IPv6 targets (the old guard was IPv6-blind)', function (string $url) {
    expect(SsrfGuard::validateUrl($url))->toBeFalse();
})->with([
    'v6 loopback' => ['http://[::1]/'],
    'v6 unique-local' => ['http://[fd00::1]/'],
]);

it('blocks non-http(s) schemes', function () {
    expect(SsrfGuard::validateUrl('ftp://8.8.8.8/'))->toBeFalse();
    expect(SsrfGuard::validateUrl('gopher://8.8.8.8/'))->toBeFalse();
});

it('blocks non-standard ports', function () {
    expect(SsrfGuard::validateUrl('http://8.8.8.8:22/'))->toBeFalse();
    expect(SsrfGuard::validateUrl('http://8.8.8.8:6379/'))->toBeFalse();
});

it('allows a public IP literal and returns a pin target', function () {
    $target = SsrfGuard::validateAndResolve('https://8.8.8.8/feed.xml');
    expect($target)->not->toBeNull()
        ->and($target['ip'])->toBe('8.8.8.8')
        ->and($target['port'])->toBe(443)
        ->and($target['scheme'])->toBe('https');
});

it('rejects malformed urls', function () {
    expect(SsrfGuard::validateUrl('not a url'))->toBeFalse();
    expect(SsrfGuard::validateUrl('http:///nohost'))->toBeFalse();
});
