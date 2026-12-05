<?php

it('health endpoint returns only status and timestamp', function () {
    $response = $this->get('/health');

    $response->assertStatus(200);
    $json = $response->json();

    expect($json)->toHaveKeys(['status', 'timestamp']);
    expect($json)->not->toHaveKeys(['version', 'commit', 'build_date', 'environment']);
});

it('health endpoint does not require auth', function () {
    $response = $this->get('/health');
    $response->assertStatus(200);
});
