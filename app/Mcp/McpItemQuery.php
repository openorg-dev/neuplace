<?php

declare(strict_types=1);

namespace App\Mcp;

use App\Enums\SourceType;
use App\Models\ExtractedEmail;
use App\Support\OriginalUrl;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class McpItemQuery
{
    public const MAX_TITLE_LENGTH = 300;

    public const MAX_SUMMARY_LENGTH = 4000;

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

        if ($scope->topics === []) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereHas('source', function (Builder $sourceQuery) use ($scope): void {
            $sourceQuery
                ->whereIn('sources.topic', $scope->topics)
                ->whereHas('userSettings', function (Builder $settingQuery) use ($scope): void {
                    $settingQuery
                        ->where('user_source_settings.user_id', $scope->userId)
                        ->active();
                });
        });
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
            'url' => self::sanitizeUrl($item->original_url),
            'has_content' => self::content($item, $scope) !== null,
        ];
    }

    /**
     * The source's name as the scope's user sees it: their custom name, else the source name.
     * Source::display_name reads auth(), which MCP requests do not have.
     */
    public static function sourceName(ExtractedEmail $item): ?string
    {
        $source = $item->source;

        if ($source === null) {
            return null;
        }

        return $source->userSettings->first()?->custom_name ?: $source->source_name;
    }

    /**
     * What Neuplace holds about an item: its summary if one exists, else the text of its body
     * (a video or post description, or the email's text), cleaned and capped. An email's text
     * is returned only when the token allows it.
     */
    public static function content(ExtractedEmail $item, McpScope $scope): ?string
    {
        // An email's summary comes from its text, so the same option gates both.
        if ($item->source_type === SourceType::Email && ! $scope->includeEmailText) {
            return null;
        }

        if (is_string($item->summary) && trim($item->summary) !== '') {
            return self::sanitizeText($item->summary, self::MAX_SUMMARY_LENGTH);
        }

        if (! is_string($item->body) || trim($item->body) === '') {
            return null;
        }

        // Drop blocks whose text is code or markup, not content.
        $html = (string) preg_replace('#<(script|style|head|noscript|template)\b[^>]*>.*?</\1\s*>#is', ' ', $item->body);
        $html = (string) preg_replace('#<(br|/p|/div|/li|/h[1-6]|/tr)\b[^>]*>#i', "\n", $html);
        $text = self::sanitizeText($html, self::MAX_SUMMARY_LENGTH * 4);

        if ($text === null) {
            return null;
        }

        $text = (string) preg_replace("/[ \t]+/u", ' ', $text);
        $text = (string) preg_replace("/\s*\n\s*/u", "\n", $text);

        return self::sanitizeText($text, self::MAX_SUMMARY_LENGTH);
    }

    public static function sanitizeText(?string $value, int $maxLength, bool $singleLine = false): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $text = strip_tags($value);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        // Strip C0 control chars and DEL, keeping \t and \n for multi-line text.
        $pattern = $singleLine ? '/[\x00-\x1F\x7F]+/u' : '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/u';
        $text = (string) preg_replace($pattern, $singleLine ? ' ' : '', $text);
        $text = trim($text);

        if ($text === '') {
            return null;
        }

        if (mb_strlen($text) > $maxLength) {
            return Str::limit($text, $maxLength, '…');
        }

        return $text;
    }

    public static function sanitizeUrl(?string $url): ?string
    {
        return OriginalUrl::sanitize($url);
    }
}
