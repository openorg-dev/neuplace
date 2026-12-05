<?php

declare(strict_types=1);

use App\Services\Tagging\TaggingVocabulary;

/*
 * The vocabulary's sole job is to ensure the model cannot step outside the closed list,
 * unlike the legacy TagMapper which mapped unknown values to "uncategorized".
 */

beforeEach(function () {
    $this->vocabulary = new TaggingVocabulary;
});

it('accepts a key that exists in the configured topic list', function () {
    $key = array_key_first(config('tagging.topics'));

    expect($this->vocabulary->normalizeTopic($key))->toBe($key);
});

it('accepts a key that exists in the configured purpose list', function () {
    $key = array_key_first(config('tagging.purposes'));

    expect($this->vocabulary->normalizePurpose($key))->toBe($key);
});

it('rejects a value the model invented', function () {
    expect($this->vocabulary->normalizeTopic('cryptozoology'))->toBeNull()
        ->and($this->vocabulary->normalizePurpose('mailing_list'))->toBeNull();
});

it('turns the unknown sentinel into a null label rather than storing it', function () {
    expect($this->vocabulary->normalizeTopic(TaggingVocabulary::UNKNOWN))->toBeNull()
        ->and($this->vocabulary->normalizePurpose(TaggingVocabulary::UNKNOWN))->toBeNull();
});

it('stores publication as no purpose, and every other purpose as itself', function () {
    expect($this->vocabulary->storedPurpose(TaggingVocabulary::DEFAULT_PURPOSE))->toBeNull()
        ->and($this->vocabulary->storedPurpose('company_updates'))->toBe('company_updates')
        ->and($this->vocabulary->storedPurpose('mailing_list'))->toBeNull()
        ->and($this->vocabulary->storedPurpose(null))->toBeNull();
});

it('does not confuse a purpose key for a topic key', function () {
    expect($this->vocabulary->normalizeTopic('publication'))->toBeNull()
        ->and($this->vocabulary->normalizePurpose('software_development'))->toBeNull();
});

it('offers every configured key to the model, plus the unknown escape', function () {
    expect($this->vocabulary->topicKeys())->toBe(array_keys(config('tagging.topics')))
        ->and($this->vocabulary->purposeKeys())->toBe(array_keys(config('tagging.purposes')))
        ->and($this->vocabulary->topicKeys())->not->toContain(TaggingVocabulary::UNKNOWN);
});

it('writes every list entry into the prompt block with its definition', function () {
    $block = $this->vocabulary->topicBlock();

    foreach (config('tagging.topics') as $key => $entry) {
        expect($block)->toContain($key)->toContain($entry['definition']);
    }
});

it('gives every configured tag an icon that exists', function () {
    foreach ([...$this->vocabulary->topicKeys(), ...$this->vocabulary->purposeKeys()] as $key) {
        $icon = $this->vocabulary->tagIcon($key);

        expect($icon)->not->toBe('phosphor-tag-fill', "{$key} has no icon")
            ->and(base_path('vendor/codeat3/blade-phosphor-icons/resources/svg/'.substr($icon, strlen('phosphor-')).'.svg'))->toBeFile();
    }
});

it('falls back to the plain tag icon for uncategorized and unknown keys', function () {
    expect($this->vocabulary->tagIcon(TaggingVocabulary::UNCATEGORIZED))->toBe('phosphor-tag-fill')
        ->and($this->vocabulary->tagIcon('cryptozoology'))->toBe('phosphor-tag-fill');
});
