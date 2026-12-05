<?php

use App\Services\EmailExtractionService;

/**
 * Gmail API's From header is already decoded UTF-8; non-ASCII letters must be preserved.
 */
function parseFrom(?string $raw): array
{
    $service = (new ReflectionClass(EmailExtractionService::class))->newInstanceWithoutConstructor();
    $method = new ReflectionMethod(EmailExtractionService::class, 'parseEmailAddress');

    return $method->invoke($service, $raw);
}

it('keeps non-ASCII letters in an already decoded From header', function () {
    expect(parseFrom('Example Bilgilendirme Servisi <bilgi@mail.example.com>'))
        ->toBe(['Example Bilgilendirme Servisi', 'bilgi@mail.example.com']);
});

it('still decodes an RFC 2047 encoded From header', function () {
    expect(parseFrom('=?UTF-8?B?Q2Fmw6kgQ3LDqG1l?= <bilgi@example.com>'))
        ->toBe(['Café Crème', 'bilgi@example.com']);
});

it('returns only the address when there is no display name', function () {
    expect(parseFrom('bilgi@example.com'))->toBe([null, 'bilgi@example.com']);
});
