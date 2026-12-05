<?php

declare(strict_types=1);

use App\Models\Source;
use App\Services\Tagging\DTO\ClassificationInput;

/*
 * Legacy stored descriptions that predate sanitization must still be stripped before reaching the classifier.
 */
it('never hands the provider a contact detail from an older stored description', function () {
    $source = new Source([
        'source_name' => 'Aqua City',
        'description' => 'Fishing and outdoors. Business: aqua.city@example.com or +90 532 123 45 67',
    ]);

    $sent = ClassificationInput::fromSource($source)->toArray()['description'];

    expect($sent)->toContain('Fishing and outdoors')
        ->not->toContain('@')
        ->not->toContain('532');
});
