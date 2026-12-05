<x-layouts.app title="Pulse Intelligence - All Scenarios">
  <div class="max-w-4xl mx-auto py-12 px-4">
    <div class="mb-12">
      <h1 class="text-3xl font-bold mb-2">Pulse Intelligence (v2.9)</h1>
      <p class="text-zinc-400">Previewing the **Signal Purity (v2.9)** Engine with hardened mathematical guards and zero-noise thresholds.</p>
    </div>

    <div class="grid grid-cols-1 gap-8">
      @php
        $scenarios = [
          [
            'key' => 'debug_burst_high',
            'title' => 'Activity Spike',
            'sourceName' => 'Design Team',
            'description_key' => 'pulse.activity.burst',
            'description_meta' => ['count' => 12, 'hours' => 24],
            'rationale_key' => 'pulse.activity.rationale.growth',
            'rationale_meta' => ['ratio' => 3.2],
            'rationale_type' => 'growth',
            'subjectType' => 'source',
            'icon' => 'fire-fill',
            'score' => 100,
            'actions' => [['label' => 'Review', 'type' => 'open_source', 'payload' => ['slug' => 'design-team']], ['label' => 'Dismiss', 'type' => 'dismiss', 'payload' => []]],
          ],
          [
            'key' => 'debug_burst_extreme',
            'title' => 'Activity Spike',
            'sourceName' => 'Founder List',
            'description_key' => 'pulse.activity.burst',
            'description_meta' => ['count' => 45, 'hours' => 24],
            'rationale_key' => 'pulse.activity.rationale.growth',
            'rationale_meta' => ['ratio' => 14.5], // Should clamp to 10.0x
            'rationale_type' => 'growth',
            'subjectType' => 'source',
            'icon' => 'fire-fill',
            'score' => 100,
            'actions' => [['label' => 'Review', 'type' => 'open_source', 'payload' => ['slug' => 'founders']], ['label' => 'Dismiss', 'type' => 'dismiss', 'payload' => []]],
          ],
          [
            'key' => 'debug_unread_behavior',
            'title' => 'Personal Digest',
            'sourceName' => null,
            'description_key' => 'pulse.user.unread',
            'description_meta' => ['count' => 24],
            'rationale_key' => 'pulse.user.rationale.behavior.patterns',
            'rationale_meta' => [],
            'rationale_type' => 'behavior',
            'subjectType' => 'user',
            'hasSource' => false,
            'icon' => 'stack-fill',
            'score' => 90,
            'actions' => [['label' => 'Catch up now', 'type' => 'open_source', 'payload' => []], ['label' => 'Dismiss', 'type' => 'dismiss', 'payload' => []]],
          ],
          [
            'key' => 'debug_back_temporal',
            'title' => 'Welcome Back',
            'sourceName' => 'Figma Blog',
            'description_key' => 'pulse.source.comeback',
            'description_meta' => ['days' => 45],
            'rationale_key' => 'pulse.source.rationale.temporal.silence',
            'rationale_meta' => ['days' => 45],
            'rationale_type' => 'temporal',
            'subjectType' => 'source',
            'icon' => 'clock-counter-clockwise',
            'score' => 80,
            'actions' => [['label' => 'View Updates', 'type' => 'open_source', 'payload' => ['slug' => 'figma-blog']], ['label' => 'Dismiss', 'type' => 'dismiss', 'payload' => []]],
          ],
          [
            'key' => 'debug_ghost_temporal',
            'title' => 'Ghosting?',
            'sourceName' => 'Laravel News',
            'description_key' => 'pulse.source.ghost',
            'description_meta' => ['days' => 30],
            'rationale_key' => 'pulse.source.rationale.temporal.silence',
            'rationale_meta' => ['days' => 30],
            'rationale_type' => 'temporal',
            'subjectType' => 'source',
            'icon' => 'ghost-fill',
            'score' => 75,
            'actions' => [['label' => 'Unsubscribe', 'type' => 'unsubscribe', 'payload' => ['slug' => 'laravel-news']], ['label' => 'Dismiss', 'type' => 'dismiss', 'payload' => []]],
          ],
          [
            'key' => 'debug_anomaly_spike',
            'title' => 'Unusual Pattern',
            'sourceName' => 'Internal Tools',
            'description_key' => 'pulse.activity.burst',
            'description_meta' => ['count' => 8, 'hours' => 24],
            'rationale_key' => 'pulse.activity.rationale.anomaly.spike',
            'rationale_meta' => [],
            'rationale_type' => 'anomaly',
            'subjectType' => 'source',
            'icon' => 'chart-line-up',
            'score' => 85,
            'actions' => [['label' => 'Review', 'type' => 'open_source', 'payload' => ['slug' => 'internal-tools']], ['label' => 'Dismiss', 'type' => 'dismiss', 'payload' => []]],
          ],
        ];
      @endphp

      @foreach($scenarios as $insight)
        <div class="border border-zinc-800 rounded-xl p-2 bg-zinc-900/10">
          <div class="px-4 py-2 border-b border-zinc-800 mb-4 flex justify-between items-center decoration-dotted">
            <span class="text-xs font-mono text-zinc-500 uppercase tracking-widest">{{ $insight['key'] }}</span>
            <span class="text-xs font-mono text-teal-600/80">Rationale: {{ $insight['rationale_type'] }}</span>
          </div>
          @livewire('pulse.pulse-card', ['insight' => $insight], key($insight['key']))
        </div>
      @endforeach
    </div>
  </div>
</x-layouts.app>