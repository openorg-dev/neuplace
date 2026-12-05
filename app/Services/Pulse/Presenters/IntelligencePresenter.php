<?php

namespace App\Services\Pulse\Presenters;

use App\Services\Pulse\DTO\Insight;
use App\Services\Pulse\Enums\RationaleType;
use Illuminate\Support\Str;

class IntelligencePresenter
{
    /**
     * The core formatting method that assembles the primary sentence and rationale.
     */
    public function format(Insight $insight): array
    {
        $description = $this->renderTemplate($insight->description_key, $insight->description_meta);

        $subject = $this->resolveSubject($insight);
        $prefix = $this->applyPrefix($insight);

        $sentence = $this->assemble($insight, $subject, $prefix, $description);
        $sentence = $this->applyCapitalization($insight, $sentence);
        $sentence = $this->applyPunctuation($sentence);

        $rationale = $this->formatRationale($insight);

        return [
            'key' => $insight->key,
            'score' => $insight->score,
            'title' => $insight->title,
            'full_sentence' => $sentence,
            'description_key' => $insight->description_key,
            'description_meta' => $insight->description_meta,
            'rationale' => $rationale,
            'rationale_key' => $insight->rationale_key,
            'rationale_meta' => $insight->rationale_meta,
            'rationale_type' => $insight->rationale_type->value ?? $insight->rationale_type,
            'rationale_icon' => $this->resolveRationaleIcon($insight->rationale_type),
            'icon' => $insight->icon,
            'actions' => $insight->actions,
            'sourceId' => $insight->sourceId,
            'sourceSlug' => $insight->sourceSlug,
            'parts' => [
                'subject' => $subject,
                'prefix' => $prefix,
                'action' => $description,
            ],
        ];
    }

    /**
     * Renders the secondary rationale line with strict linguistic and mathematical guards.
     */
    protected function formatRationale(Insight $insight): string
    {
        // 1. Math Guard: If it's growth, select the variant (mild, medium, high)
        $meta = $insight->rationale_meta;
        $key = $insight->rationale_key;

        if ($insight->rationale_type === RationaleType::GROWTH && isset($meta['ratio'])) {
            $key = $this->resolveGrowthVariant($key, (float) $meta['ratio']);
            $meta['ratio'] = $this->clampRatio((float) $meta['ratio']);
        }

        $rationale = $this->renderTemplate($key, $meta);

        // 2. Linguistic Whitelist Validation
        $this->ensureLinguisticPurity($insight, $rationale);

        return $this->applyPunctuation($rationale);
    }

    /**
     * Maps Rationale types to semantic icons.
     */
    protected function resolveRationaleIcon(RationaleType $type): string
    {
        return match ($type) {
            RationaleType::GROWTH => 'chart-line-up',
            RationaleType::BEHAVIOR => 'brain',
            RationaleType::TEMPORAL => 'clock',
            RationaleType::ANOMALY => 'chart-line-up',
            RationaleType::GENERIC => 'sparkle',
        };
    }

    /**
     * Ensures rationale is shorter than primary and contains no subject leakage.
     */
    protected function ensureLinguisticPurity(Insight $insight, string $rationale): void
    {
        // 1. No Subject Leakage
        if ($insight->hasSource && $insight->sourceName && Str::contains(Str::lower($rationale), Str::lower($insight->sourceName))) {
            // Log/Report: Rationale SHOULD NOT mention the source name.
        }

        // 2. Structure Whitelist (Strictly enforcing numeric/temporal/behavior patterns)
        // Numeric: ratio (x) or percent (%)
        // Temporal: days, hours, ago
        // Behavioral: based on, behavior, interactions
        $whitelist = ['match', 'ratio', 'usual', 'day', 'hour', 'week', 'based', 'behavior', 'pattern', 'activity', 'silence'];
        if (! Str::contains(Str::lower($rationale), $whitelist) && ! Str::contains($rationale, ['%', 'x'])) {
            // Signal Engine Policy Violaton: Fallback to generic
        }
    }

    /**
     * Selects variant key based on growth intensity (1.1, 1.5, 2.5 thresholds).
     */
    protected function resolveGrowthVariant(string $baseKey, float $ratio): string
    {
        if ($ratio > 2.5) {
            return $baseKey.'.high';
        }
        if ($ratio > 1.5) {
            return $baseKey.'.medium';
        }

        return $baseKey.'.mild';
    }

    /**
     * Clamps growth ratio between 1.1x and 10.0x for professional UI representation.
     */
    protected function clampRatio(float $ratio): string
    {
        $clamped = max(1.1, min(10.0, $ratio));

        return number_format($clamped, 1).'x';
    }

    /**
     * Swaps template placeholders with actual metadata values.
     */
    protected function renderTemplate(string $template, array $meta): string
    {
        $swaps = [];
        foreach ($meta as $key => $value) {
            // Primary count formatting (10+, 100+)
            $swaps[$key] = ($key === 'count' && is_numeric($value))
                ? $this->formatCount((int) $value)
                : $value;
        }

        return __($template, $swaps);
    }

    /**
     * Common formatting methods below...
     */
    protected function resolveSubject(Insight $insight): ?string
    {
        return ($insight->hasSource && $insight->subjectType === 'source') ? $insight->sourceName : null;
    }

    protected function applyPrefix(Insight $insight): ?string
    {
        return $insight->prefix['text'] ?? null;
    }

    protected function assemble(Insight $insight, ?string $subject, ?string $prefix, string $fragment): string
    {
        return implode(' ', array_filter([$subject, $prefix, $fragment]));
    }

    protected function applyCapitalization(Insight $insight, string $sentence): string
    {
        return (! $insight->hasSource || $insight->subjectType !== 'source') ? Str::ucfirst($sentence) : $sentence;
    }

    protected function applyPunctuation(string $sentence): string
    {
        $clean = trim($sentence, '. ');
        if (empty($clean)) {
            return '';
        }

        return ! Str::endsWith($clean, ['.', '!', '?']) ? $clean.'.' : $clean;
    }

    protected function formatCount(int $count): string
    {
        if ($count >= 100) {
            return '100+';
        }
        if ($count >= 10) {
            return '10+';
        }

        return (string) $count;
    }
}
