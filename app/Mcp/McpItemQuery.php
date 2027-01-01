<?php

declare(strict_types=1);

namespace App\Mcp;

use App\Enums\SourceType;
use App\Models\ExtractedEmail;
use App\Models\McpToken;
use App\Support\OriginalUrl;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class McpItemQuery
{
    public const MAX_TITLE_LENGTH = 300;

    public const MAX_SUMMARY_LENGTH = 4000;

    public const MAX_RAW_BODY_BYTES = 500_000;

    /** HTML tags removed from titles, names and summaries. Any other "<" there is text: "I <3 SQL", "List<T>". */
    private const PLAIN_TEXT_TAGS = 'a|abbr|b|big|blockquote|br|center|cite|code|del|div|em|font|h[1-6]|hr|i|iframe|img|ins|li|mark|ol|p|pre|q|s|script|small|span|strike|strong|style|sub|sup|table|tbody|td|th|tr|u|ul';

    /**
     * Single, mandatory query builder for all MCP tools.
     *
     * @return Builder<ExtractedEmail>
     */
    public static function for(McpScope $scope): Builder
    {
        $query = ExtractedEmail::query()
            ->with(['source.userSettings' => fn ($q) => $q->where('user_source_settings.user_id', $scope->userId)])
            ->where('extracted_emails.user_id', $scope->userId);

        if (! $scope->includeGmail) {
            self::excludeGmailItems($query);
        }

        if ($scope->collections === []) {
            return $query->whereRaw('1 = 0');
        }

        $fixed = array_values(array_filter(
            $scope->collections,
            static fn (string $key): bool => $scope->isFixedCollection($key),
        ));
        $topics = array_values(array_filter(
            $scope->collections,
            static fn (string $key): bool => ! $scope->isFixedCollection($key),
        ));

        return $query->where(function (Builder $orQuery) use ($scope, $fixed, $topics): void {
            foreach ($fixed as $collection) {
                $orQuery->orWhere(fn (Builder $q) => self::applyCollectionConstraint($q, $scope, $collection));
            }

            if ($topics !== []) {
                $orQuery->orWhereHas('source', function (Builder $sourceQuery) use ($scope, $topics): void {
                    $sourceQuery
                        ->whereIn('sources.topic', $topics)
                        ->whereHas('userSettings', function (Builder $settingQuery) use ($scope): void {
                            $settingQuery
                                ->where('user_source_settings.user_id', $scope->userId)
                                ->active();
                        });
                });
            }
        });
    }

    /**
     * Query a single exposed collection through the same mandatory scope gate.
     *
     * @return Builder<ExtractedEmail>
     */
    public static function forCollection(McpScope $scope, string $collection): Builder
    {
        if (! $scope->allowsCollection($collection)) {
            return self::for($scope)->whereRaw('1 = 0');
        }

        return self::for($scope)->where(
            fn (Builder $q) => self::applyCollectionConstraint($q, $scope, $collection),
        );
    }

    private static function applyCollectionConstraint(Builder $query, McpScope $scope, string $collection): void
    {
        match ($collection) {
            // Same rules as the app's Favorites and Watchlist pages: a favorite shows whatever the
            // source's status, and the watchlist leaves out only disabled sources.
            McpToken::COLLECTION_FAVORITES => $query->whereHas('source.userSettings', function (Builder $settingQuery) use ($scope): void {
                $settingQuery
                    ->where('user_source_settings.user_id', $scope->userId)
                    ->where('user_source_settings.is_favorite', true);
            }),
            McpToken::COLLECTION_WATCHLIST => $query->whereHas('source.userSettings', function (Builder $settingQuery) use ($scope): void {
                $settingQuery
                    ->where('user_source_settings.user_id', $scope->userId)
                    ->whereNotNull('user_source_settings.watchlist_type')
                    ->where(fn (Builder $status) => $status
                        ->whereNull('user_source_settings.status')
                        ->orWhere('user_source_settings.status', '!=', 'disabled'));
            }),
            McpToken::COLLECTION_SAVED => $query->whereNotNull('extracted_emails.saved_at'),
            McpToken::COLLECTION_ALL => $query->whereHas('source.userSettings', function (Builder $settingQuery) use ($scope): void {
                $settingQuery
                    ->where('user_source_settings.user_id', $scope->userId)
                    ->active();
            }),
            default => $query->whereHas('source', function (Builder $sourceQuery) use ($scope, $collection): void {
                $sourceQuery
                    ->where('sources.topic', $collection)
                    ->whereHas('userSettings', function (Builder $settingQuery) use ($scope): void {
                        $settingQuery
                            ->where('user_source_settings.user_id', $scope->userId)
                            ->active();
                    });
            }),
        };
    }

    /**
     * Exclude Gmail items (item or its source has source_type = 'email').
     * Items with an rss type whose source is missing stay.
     *
     * @param  Builder<ExtractedEmail>  $query
     * @return Builder<ExtractedEmail>
     */
    public static function excludeGmailItems(Builder $query): Builder
    {
        return $query
            ->where(function (Builder $q): void {
                $q->whereNull('extracted_emails.source_type')
                    ->orWhere('extracted_emails.source_type', '!=', SourceType::Email->value);
            })
            ->whereDoesntHave('source', function (Builder $sourceQuery): void {
                $sourceQuery->where('sources.source_type', SourceType::Email->value);
            });
    }

    public static function isGmailItem(ExtractedEmail $item): bool
    {
        return $item->source_type === SourceType::Email
            || $item->source?->source_type === SourceType::Email;
    }

    public static function escapeLike(string $value): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
    }

    /**
     * @return array{id: string|null, title: string|null, source: string|null, sent_at: string|null, url: string|null, has_content: bool}
     */
    public static function formatSummaryItem(ExtractedEmail $item, McpScope $scope): array
    {
        return [
            'id' => $item->public_id,
            'title' => self::sanitizeText($item->subject, self::MAX_TITLE_LENGTH, true),
            'source' => self::sanitizeText(self::sourceName($item), 120, true),
            'sent_at' => $item->sent_at?->toIso8601String(),
            'url' => self::itemUrl($item),
            'has_content' => self::content($item, $scope) !== null,
        ];
    }

    /**
     * The source's name as the scope's user sees it: their custom name, else the source name.
     * For Gmail items, any email address is reduced to its domain only.
     * Source::display_name reads auth(), which MCP requests do not have.
     */
    public static function sourceName(ExtractedEmail $item): ?string
    {
        $source = $item->source;

        if ($source === null) {
            return null;
        }

        $name = $source->userSettings->first()?->custom_name ?: $source->source_name;

        if (! is_string($name)) {
            return null;
        }

        if (self::isGmailItem($item) && preg_match('/[A-Za-z0-9.!#$%&\'*+\/=?^_`{|}~-]+@([A-Za-z0-9-]+(?:\.[A-Za-z0-9-]+)+)/', $name, $matches) === 1) {
            return strtolower($matches[1]);
        }

        return $name;
    }

    public static function itemUrl(ExtractedEmail $item): ?string
    {
        if (self::isGmailItem($item)) {
            return null;
        }

        return self::sanitizeUrl($item->original_url);
    }

    /**
     * What Neuplace holds about an item: its summary if one exists, else the text of its body
     * (a video or post description), cleaned and capped. Gmail items never return content.
     */
    public static function content(ExtractedEmail $item, McpScope $scope): ?string
    {
        if (self::isGmailItem($item)) {
            return null;
        }

        if (is_string($item->summary) && trim($item->summary) !== '') {
            return self::sanitizeText($item->summary, self::MAX_SUMMARY_LENGTH);
        }

        if (! is_string($item->body) || trim($item->body) === '') {
            return null;
        }

        return self::cleanBody($item->body, self::MAX_SUMMARY_LENGTH);
    }

    /**
     * Clean HTML/raw body into visible plain text, bounded to MAX_RAW_BODY_BYTES before regexes.
     */
    public static function cleanBody(?string $body, ?int $maxLength = null): ?string
    {
        if (! is_string($body) || trim($body) === '') {
            return null;
        }

        $bounded = mb_strcut($body, 0, self::MAX_RAW_BODY_BYTES, 'UTF-8');

        // Drop blocks whose text is code or markup, not content.
        $html = self::safePregReplace('#<(script|style|head|noscript|template)\b[^>]*>.*?</\1\s*>#is', ' ', $bounded);
        // The cut above can leave a script or style block open. An open <head> is valid HTML, so it stays.
        $html = self::safePregReplace('#<(script|style)\b[^>]*>.*$#is', ' ', $html);
        $html = self::safePregReplace('#<(br|/p|/div|/li|/h[1-6]|/tr)\b[^>]*>#i', "\n", $html);
        // strip_tags() reads any "<" before a non-space as a tag and would cut the text at "<3".
        $html = self::safePregReplace('#<(?![a-z/!?])#i', '&lt;', $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = self::safePregReplace('/[ \t]+/u', ' ', $text);
        $text = self::safePregReplace('/\s*\n\s*/u', "\n", $text);

        return self::finishText($text, $maxLength);
    }

    /**
     * Clean a plain-text field (title, name, summary) that may carry a little HTML.
     */
    public static function sanitizeText(?string $value, ?int $maxLength, bool $singleLine = false): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $text = self::safePregReplace('#<!--.*?-->|</?(?:'.self::PLAIN_TEXT_TAGS.')(?:\s+[\w:-]+\s*=[^<>]*+)?\s*/?>#is', '', $value);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return self::finishText($text, $maxLength, $singleLine);
    }

    private static function finishText(string $text, ?int $maxLength, bool $singleLine = false): ?string
    {
        // Strip C0 control chars and DEL, keeping \t and \n for multi-line text.
        $pattern = $singleLine ? '/[\x00-\x1F\x7F]+/u' : '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/u';
        $text = self::safePregReplace($pattern, $singleLine ? ' ' : '', $text);
        $text = trim($text);

        if ($text === '') {
            return null;
        }

        if ($maxLength !== null && mb_strlen($text) > $maxLength) {
            return Str::limit($text, $maxLength, '…');
        }

        return $text;
    }

    private static function safePregReplace(string $pattern, string $replacement, string $subject): string
    {
        $result = preg_replace($pattern, $replacement, $subject);

        return is_string($result) ? $result : $subject;
    }

    public static function sanitizeUrl(?string $url): ?string
    {
        return OriginalUrl::sanitize($url);
    }
}
