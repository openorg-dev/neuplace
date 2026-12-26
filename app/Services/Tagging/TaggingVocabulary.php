<?php

declare(strict_types=1);

namespace App\Services\Tagging;

use App\Models\Source;
use App\Models\User;

/**
 * Single reader for closed lists in config/tagging.php so prompts,
 * schemas, and validation stay in sync.
 */
class TaggingVocabulary
{
    /**
     * Explicit sentinel for "not enough evidence"; avoids inconsistent null
     * handling across LLM providers.
     */
    public const UNKNOWN = 'unknown';

    /**
     * Kept in the model vocabulary so newsletters are recognized as publications,
     * but stored as null (storedPurpose) so the UI and search index treat them
     * as having no extra purpose tag.
     */
    public const DEFAULT_PURPOSE = 'publication';

    /**
     * Virtual tag for classified sources with no displayable tag; not in config
     * lists so it can share /topics/{key}.
     */
    public const UNCATEGORIZED = 'uncategorized';

    public const UNCATEGORIZED_LABEL = 'Uncategorized';

    /**
     * @return array<int, string>
     */
    public function topicKeys(): array
    {
        return array_keys(config('tagging.topics', []));
    }

    /**
     * @return array<int, string>
     */
    public function purposeKeys(): array
    {
        return array_keys(config('tagging.purposes', []));
    }

    public function isValidTopic(?string $key): bool
    {
        return $key !== null && in_array($key, $this->topicKeys(), true);
    }

    public function isValidPurpose(?string $key): bool
    {
        return $key !== null && in_array($key, $this->purposeKeys(), true);
    }

    /**
     * Maps raw model output to a canonical topic key (unlisted values become null).
     */
    public function normalizeTopic(?string $raw): ?string
    {
        return $this->isValidTopic($raw) ? $raw : null;
    }

    public function normalizePurpose(?string $raw): ?string
    {
        return $this->isValidPurpose($raw) ? $raw : null;
    }

    public function storedPurpose(?string $purpose): ?string
    {
        return $purpose === self::DEFAULT_PURPOSE ? null : $this->normalizePurpose($purpose);
    }

    /**
     * Single tag shown to users: topic if present, otherwise a browsable purpose.
     */
    public function displayTag(?string $topic, ?string $purpose): ?string
    {
        if ($this->isValidTopic($topic)) {
            return $topic;
        }

        return $this->isBrowsablePurpose($purpose) ? $purpose : null;
    }

    /**
     * Display tag for reader/source headers (includes opt-in check and Uncategorized fallback).
     *
     * @return array{key: string, label: string, url: string, empty: bool}|null
     */
    public function displayTagFor(
        ?string $topic,
        ?string $purpose,
        ?string $statusTagging,
        ?User $user,
        bool $showEmptyState = true,
    ): ?array {
        if (! $user?->usesAutoTagging()) {
            return null;
        }

        $tag = $this->displayTag($topic, $purpose);
        $label = $this->tagLabel($tag);

        if ($label !== null && $tag !== null) {
            return [
                'key' => $tag,
                'label' => $label,
                'url' => route('topics.viewer', $tag),
                'empty' => false,
            ];
        }

        if ($showEmptyState && $statusTagging === Source::STATUS_SUCCESS) {
            return [
                'key' => self::UNCATEGORIZED,
                'label' => self::UNCATEGORIZED_LABEL,
                'url' => route('topics.viewer', self::UNCATEGORIZED),
                'empty' => true,
            ];
        }

        return null;
    }

    /**
     * Topic and purpose keys do not collide, so both share /topics/{key}.
     */
    public function isBrowsableTag(?string $key): bool
    {
        return $this->isValidTopic($key) || $this->isBrowsablePurpose($key) || $key === self::UNCATEGORIZED;
    }

    public function isBrowsablePurpose(?string $key): bool
    {
        return $this->isValidPurpose($key) && $key !== self::DEFAULT_PURPOSE;
    }

    /**
     * Returns null for unlisted keys so stale keys render nothing.
     */
    public function tagLabel(?string $key): ?string
    {
        if ($this->isValidTopic($key)) {
            return config("tagging.topics.{$key}.label");
        }

        if ($key === self::UNCATEGORIZED) {
            return self::UNCATEGORIZED_LABEL;
        }

        return $this->isValidPurpose($key) ? config("tagging.purposes.{$key}.label") : null;
    }

    /**
     * Returns the Blade icon component name for a tag (falls back to generic tag icon).
     */
    public function tagIcon(?string $key): string
    {
        $icon = null;

        if ($this->isValidTopic($key)) {
            $icon = config("tagging.topics.{$key}.icon");
        } elseif ($this->isValidPurpose($key)) {
            $icon = config("tagging.purposes.{$key}.icon");
        }

        // Topic icons use the filled variant.
        return 'phosphor-'.($icon ?: 'tag').'-fill';
    }

    public function topicBlock(): string
    {
        return $this->block(config('tagging.topics', []));
    }

    public function purposeBlock(): string
    {
        return $this->block(config('tagging.purposes', []));
    }

    /**
     * @param  array<string, array{label: string, definition: string}>  $entries
     */
    private function block(array $entries): string
    {
        $lines = [];

        foreach ($entries as $key => $entry) {
            $lines[] = sprintf('- %s (%s): %s', $key, $entry['label'], $entry['definition']);
        }

        return implode("\n", $lines);
    }
}
