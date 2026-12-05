<?php

beforeEach(function () {
    config([
        'csp.enabled' => true,
        'csp.enabled_while_hot_reloading' => true,
    ]);
});

it('renders the custom 404 page with heading, home link, and Content-Security-Policy header on an unknown path', function () {
    $response = $this->get('/non-existent-route-for-404-test');

    $response->assertNotFound();
    $response->assertSeeText('Page not found');
    $response->assertSeeText("This page doesn't exist or may have moved.", false);
    $response->assertSee('href="'.url('/').'"', false);
    $response->assertDontSee('non-existent-route-for-404-test');

    expect($response->headers->has('Content-Security-Policy'))->toBeTrue();
    expect((string) $response->headers->get('Content-Security-Policy'))->toContain('nonce-');
});
