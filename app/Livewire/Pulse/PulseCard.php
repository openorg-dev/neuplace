<?php

namespace App\Livewire\Pulse;

use App\Models\PulseEvent;
use App\Services\Feed\FeedDataBuilder;
use App\Services\Pulse\DTO\Insight;
use App\Services\Pulse\Enums\RationaleType;
use App\Services\Pulse\Presenters\IntelligencePresenter;
use App\Services\Pulse\PulseActionService;
use App\Services\Pulse\PulseEngine;
use App\Services\Viewer\SourcePayloadBuilder;
use App\Traits\Updates\ResolvesSourceMetrics;
use Livewire\Component;

class PulseCard extends Component
{
    use ResolvesSourceMetrics;

    public ?array $insight = null;

    public function mount(
        PulseEngine $engine,
        FeedDataBuilder $builder,
        IntelligencePresenter $presenter,
        ?array $insight = null
    ): void {
        if ($insight) {
            // Re-hydrate and re-present to ensure v2.8 signal engine standards
            $this->insight = $this->hydrateAndPresent($presenter, $insight);
            $this->logShownEvent(); // 🛡️ Ensure we have a fresh event to dismiss

            return;
        }
        $this->loadInsight($engine, $builder, $presenter);
    }

    protected function loadInsight(
        PulseEngine $engine,
        FeedDataBuilder $builder,
        IntelligencePresenter $presenter
    ): void {
        try {
            $user = auth()->user();
            $dataset = $builder->build($user);
            $insightObj = $engine->run($user, $dataset);

            if ($insightObj) {
                $presentation = $presenter->format($insightObj);

                $this->insight = [
                    'key' => $insightObj->key,
                    'title' => $insightObj->title,
                    'full_sentence' => $presentation['full_sentence'],
                    'rationale' => $presentation['rationale'],
                    'rationale_icon' => $presentation['rationale_icon'],
                    'parts' => $presentation['parts'],
                    'highlight' => $insightObj->highlight,
                    'icon' => $insightObj->icon,
                    'actions' => $insightObj->actions,
                    'sourceId' => $insightObj->sourceId,
                    'sourceSlug' => $insightObj->sourceSlug,
                    'score' => $insightObj->score,
                ];
                $this->logShownEvent();
            } else {
                $this->insight = null;
            }
        } catch (\Exception $e) {
            report($e);
            $this->insight = null;
        }
    }

    protected function logShownEvent(): void
    {
        if (empty($this->insight) || ! isset($this->insight['key']) || str_starts_with($this->insight['key'], 'debug_')) {
            return;
        }

        PulseEvent::create([
            'user_id' => auth()->id(),
            'insight_key' => $this->insight['key'],
            'source_id' => $this->insight['sourceId'] ?? null,
            'shown_at' => now(),
        ]);
    }

    public function dismiss(): void
    {
        if (! $this->insight) {
            return;
        }
        $this->executeAction('dismiss', []);
    }

    public function performAction(int $index): void
    {
        if (! $this->insight || ! isset($this->insight['actions'][$index])) {
            return;
        }

        $action = $this->insight['actions'][$index];
        $this->executeAction($action['type'], $action['payload'] ?? []);
    }

    protected function executeAction(string $type, array $payload): void
    {
        $userId = auth()->id();
        $user = auth()->user();
        $actionService = app(PulseActionService::class);
        $engine = app(PulseEngine::class);
        $builder = app(FeedDataBuilder::class);
        $presenter = app(IntelligencePresenter::class);

        $success = $actionService->handle(
            $user,
            $this->insight['key'],
            $type,
            $payload
        );

        if ($success) {
            if ($type === 'open_url') {
                if (! empty($payload['navigate'])) {
                    $this->redirect($payload['url'], navigate: true);

                    return;
                }
                $this->dispatch('ui.stack.push', $payload);

                return;
            }

            if ($type === 'open_source') {
                $sourceIdentifier = $this->insight['sourceId'] ?? $payload['slug'] ?? $this->insight['sourceSlug'] ?? null;
                if ($sourceIdentifier) {
                    $this->dispatch('ui.stack.push', SourcePayloadBuilder::build($sourceIdentifier, [
                        'from' => 'pulse-card',
                    ]));

                    return;
                }

                $this->dispatch('ui.stack.push', [
                    'url' => route('sources.index'),
                    'title' => 'Sources',
                    'context' => 'sources',
                    'type' => 'list',
                ]);

                return;
            }

            if ($type === 'dismiss') {
                $this->insight = null;
            } else {
                $this->loadInsight($engine, $builder, $presenter);
            }
        }
    }

    protected function hydrateAndPresent(IntelligencePresenter $presenter, array $data): array
    {
        try {
            $dto = new Insight(
                key: $data['key'],
                score: $data['score'],
                title: $data['title'],
                description_key: $data['description_key'] ?? $data['template'] ?? '',
                description_meta: $data['description_meta'] ?? $data['meta'] ?? [],
                rationale_key: $data['rationale_key'] ?? 'pulse.system.rationale.generic.stable',
                rationale_meta: $data['rationale_meta'] ?? [],
                rationale_type: RationaleType::tryFrom($data['rationale_type'] ?? 'generic') ?? RationaleType::GENERIC,
                subjectType: $data['subjectType'] ?? 'source',
                hasSource: $data['hasSource'] ?? (! empty($data['sourceName'])),
                sourceName: $data['sourceName'] ?? null,
                prefix: $data['prefix'] ?? null,
                icon: $data['icon'] ?? null,
                highlight: $data['highlight'] ?? null,
                actions: $data['actions'] ?? [],
                sourceId: $data['sourceId'] ?? null,
                sourceSlug: $data['sourceSlug'] ?? null,
                payload: $data['payload'] ?? [],
            );

            $presentation = $presenter->format($dto);

            return [
                'key' => $dto->key,
                'title' => $dto->title,
                'full_sentence' => $presentation['full_sentence'],
                'rationale' => $presentation['rationale'],
                'rationale_icon' => $presentation['rationale_icon'],
                'parts' => $presentation['parts'],
                'highlight' => $dto->highlight,
                'icon' => $dto->icon,
                'actions' => $dto->actions,
                'sourceId' => $dto->sourceId,
                'sourceSlug' => $dto->sourceSlug,
                'score' => $dto->score,
            ];
        } catch (\Exception $e) {
            report($e);

            return [];
        }
    }

    public function render()
    {
        return view('livewire.pulse.pulse-card');
    }
}
