<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use App\Services\Tagging\TaggingVocabulary;
use Illuminate\Validation\ValidationException;

class AsidePreferenceService
{
    public const MAX_WIDGETS = 3;

    public const MAX_CUSTOM_TOPICS = 5;

    public const MAX_TITLE_LENGTH = 24;

    public function __construct(
        private TaggingVocabulary $vocabulary,
    ) {}

    /**
     * @return array<int, string>
     */
    public function knownTypes(): array
    {
        return array_keys(config('asides.widgets', []));
    }

    /**
     * @return array<int, array{type: string, enabled: bool, topics?: array<int, string>, title?: ?string}>
     */
    public function defaultWidgets(): array
    {
        $defaults = [];

        foreach (config('asides.widgets', []) as $type => $definition) {
            if ($definition['default'] ?? false) {
                $defaults[] = ['type' => $type, 'enabled' => true];
            }
        }

        return $defaults;
    }

    /**
     * @return array<int, array{type: string, enabled: bool, topics?: array<int, string>, title?: ?string}>
     */
    public function forUser(?User $user): array
    {
        $configured = $user?->preferences['aside']['widgets'] ?? null;

        if (! is_array($configured)) {
            return $this->defaultWidgets();
        }

        $knownTypes = $this->knownTypes();
        $definitions = config('asides.widgets', []);
        $sanitized = [];
        $seenTypes = [];

        foreach ($configured as $widget) {
            if (! is_array($widget)) {
                continue;
            }

            $type = $widget['type'] ?? null;
            if (! is_string($type) || ! in_array($type, $knownTypes, true) || in_array($type, $seenTypes, true)) {
                continue;
            }

            $enabled = (bool) ($widget['enabled'] ?? true);

            if (! ($definitions[$type]['customizable'] ?? false)) {
                $seenTypes[] = $type;
                $sanitized[] = [
                    'type' => $type,
                    'enabled' => $enabled,
                ];
            } else {
                $rawTopics = $widget['topics'] ?? null;
                if (! is_array($rawTopics)) {
                    continue;
                }

                $validTopics = [];
                foreach ($rawTopics as $topicKey) {
                    if (is_string($topicKey) && $this->vocabulary->isBrowsableTag($topicKey) && ! in_array($topicKey, $validTopics, true)) {
                        $validTopics[] = $topicKey;
                        if (count($validTopics) >= self::MAX_CUSTOM_TOPICS) {
                            break;
                        }
                    }
                }

                if ($validTopics === []) {
                    continue;
                }

                $rawTitle = $widget['title'] ?? null;
                $title = is_string($rawTitle) ? trim($rawTitle) : null;
                $title = $title === '' ? null : ($title !== null ? mb_substr($title, 0, self::MAX_TITLE_LENGTH) : null);

                $seenTypes[] = $type;
                $sanitized[] = [
                    'type' => $type,
                    'enabled' => $enabled,
                    'topics' => $validTopics,
                    'title' => $title,
                ];
            }

            if (count($sanitized) >= self::MAX_WIDGETS) {
                break;
            }
        }

        return $sanitized !== [] ? $sanitized : $this->defaultWidgets();
    }

    /**
     * Switches one widget on in a stored preferences array, leaving order and other widgets alone.
     * Without stored widgets the defaults apply, so there is nothing to change.
     *
     * @param  array<string, mixed>  $preferences
     * @return array<string, mixed>
     */
    public function withWidgetEnabled(array $preferences, string $type): array
    {
        $widgets = $preferences['aside']['widgets'] ?? null;

        if (! is_array($widgets)) {
            return $preferences;
        }

        foreach ($widgets as $index => $widget) {
            if (is_array($widget) && ($widget['type'] ?? null) === $type) {
                $preferences['aside']['widgets'][$index]['enabled'] = true;
            }
        }

        return $preferences;
    }

    /**
     * @param  array<int, mixed>  $widgets
     * @return array<int, array{type: string, enabled: bool, topics?: array<int, string>, title?: ?string}>
     */
    public function validateAndNormalize(array $widgets): array
    {
        if (count($widgets) > self::MAX_WIDGETS) {
            throw ValidationException::withMessages([
                'widgets' => __('You can configure at most :max widgets.', ['max' => self::MAX_WIDGETS]),
            ]);
        }

        $knownTypes = $this->knownTypes();
        $definitions = config('asides.widgets', []);
        $normalized = [];
        $seenTypes = [];

        foreach ($widgets as $index => $widget) {
            if (! is_array($widget)) {
                throw ValidationException::withMessages([
                    "widgets.{$index}" => __('Invalid widget configuration.'),
                ]);
            }

            $type = $widget['type'] ?? null;
            if (! is_string($type) || ! in_array($type, $knownTypes, true)) {
                throw ValidationException::withMessages([
                    "widgets.{$index}.type" => __('Unknown widget type.'),
                ]);
            }

            if (in_array($type, $seenTypes, true)) {
                throw ValidationException::withMessages([
                    "widgets.{$index}.type" => __('Duplicate widget type.'),
                ]);
            }
            $seenTypes[] = $type;

            $enabled = (bool) ($widget['enabled'] ?? true);

            if (! ($definitions[$type]['customizable'] ?? false)) {
                $normalized[] = [
                    'type' => $type,
                    'enabled' => $enabled,
                ];

                continue;
            }

            $rawTopics = $widget['topics'] ?? null;
            if (! is_array($rawTopics)) {
                throw ValidationException::withMessages([
                    "widgets.{$index}.topics" => __('Select between 1 and :max topics.', ['max' => self::MAX_CUSTOM_TOPICS]),
                ]);
            }

            $topics = [];
            foreach ($rawTopics as $topicKey) {
                if (! is_string($topicKey) || ! $this->vocabulary->isBrowsableTag($topicKey)) {
                    throw ValidationException::withMessages([
                        "widgets.{$index}.topics" => __('One or more selected topics are invalid.'),
                    ]);
                }

                if (! in_array($topicKey, $topics, true)) {
                    $topics[] = $topicKey;
                }
            }

            if (count($topics) < 1 || count($topics) > self::MAX_CUSTOM_TOPICS) {
                throw ValidationException::withMessages([
                    "widgets.{$index}.topics" => __('Select between 1 and :max topics.', ['max' => self::MAX_CUSTOM_TOPICS]),
                ]);
            }

            $rawTitle = $widget['title'] ?? null;
            $title = is_string($rawTitle) ? trim($rawTitle) : null;
            $title = $title === '' ? null : $title;

            if ($title !== null && mb_strlen($title) > self::MAX_TITLE_LENGTH) {
                throw ValidationException::withMessages([
                    "widgets.{$index}.title" => __('Title may not exceed :max characters.', ['max' => self::MAX_TITLE_LENGTH]),
                ]);
            }

            $normalized[] = [
                'type' => $type,
                'enabled' => $enabled,
                'topics' => $topics,
                'title' => $title,
            ];
        }

        return $normalized;
    }

    /**
     * @return array<int, array{key: string, label: string}>
     */
    public function browsableTagOptions(): array
    {
        $options = [];

        foreach ($this->vocabulary->topicKeys() as $key) {
            $label = $this->vocabulary->tagLabel($key);
            if ($label !== null) {
                $options[] = ['key' => $key, 'label' => $label];
            }
        }

        foreach ($this->vocabulary->purposeKeys() as $key) {
            if ($this->vocabulary->isBrowsablePurpose($key)) {
                $label = $this->vocabulary->tagLabel($key);
                if ($label !== null) {
                    $options[] = ['key' => $key, 'label' => $label];
                }
            }
        }

        $options[] = [
            'key' => TaggingVocabulary::UNCATEGORIZED,
            'label' => TaggingVocabulary::UNCATEGORIZED_LABEL,
        ];

        return $options;
    }
}
