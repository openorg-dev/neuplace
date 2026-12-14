<?php
use function Livewire\Volt\{state, on, with, layout};
use App\Console\Commands\PruneStaleYouTubeChannelsCommand;
use App\Enums\SourceOrigin;
use App\Models\GoogleToken;
use App\Models\Integration;
use App\Models\Source;
use App\Jobs\ProcessYouTubeImport;
use App\Services\IntegrationHealthService;
use Illuminate\Support\Facades\Log;

layout('components.layouts.viewer', ['title' => __('Integrations')]);

state([])->locked();

// Skip page frame and title when embedded inside Settings > Integrations.
state(['embedded' => false]);

with(function () {
    $integrations = Integration::where('user_id', auth()->id())
        ->whereIn('provider', ['gmail', 'youtube'])
        ->get()
        ->keyBy('provider');
    $gmailIntegration = $integrations->get('gmail');
    $youtubeIntegration = $integrations->get('youtube');

    $gmailActive = $gmailIntegration && in_array($gmailIntegration->phase, [Integration::PHASE_EXTRACTING, Integration::PHASE_PROCESSING, Integration::PHASE_FINALIZING, Integration::PHASE_DONE]);
    $gmailPending = $gmailIntegration && in_array($gmailIntegration->phase, [Integration::PHASE_PENDING, Integration::PHASE_CONNECTING]);
    
    $youtubeActive = $youtubeIntegration && in_array($youtubeIntegration->phase, [Integration::PHASE_EXTRACTING, Integration::PHASE_PROCESSING, Integration::PHASE_FINALIZING, Integration::PHASE_DONE]);
    $youtubePending = $youtubeIntegration && in_array($youtubeIntegration->phase, [Integration::PHASE_PENDING, Integration::PHASE_CONNECTING]);
    $youtubePaused = $youtubeIntegration && $youtubeIntegration->phase === Integration::PHASE_PAUSED;

    $health = app(IntegrationHealthService::class);
    $token = GoogleToken::where('user_id', auth()->id())->first();
    $gmailProblem = $health->problem($gmailIntegration, $token);
    $youtubeProblem = $health->problem($youtubeIntegration, $token);

    // While YouTube is not refreshing, say when the cleanup will reach the channels.
    $youtubeCleanupNote = null;
    if ($youtubePaused || $youtubeProblem) {
        $channels = Source::where('origin', SourceOrigin::YouTube)
            ->whereHas('userSettings', fn ($q) => $q->where('user_id', auth()->id()));
        $lastRefresh = (clone $channels)
            ->where(fn ($q) => $q->whereNotNull('source_icon')->orWhereNotNull('description'))
            ->max('youtube_refreshed_at');
        $action = $youtubeProblem ? 'reconnect' : 'resume';

        if ($lastRefresh) {
            $date = PruneStaleYouTubeChannelsCommand::clearsAt(\Carbon\CarbonImmutable::parse($lastRefresh))
                ->timezone(auth()->user()->timezone ?? 'UTC')
                ->format('F j');
            $youtubeCleanupNote = "Channel icons and descriptions will be cleared on {$date} unless you {$action}.";
        } elseif ($channels->exists()) {
            $youtubeCleanupNote = "Channel icons and descriptions were cleared after 30 days. They come back when you {$action}.";
        }
    }

    return [
        'gmailIntegration' => $gmailIntegration,
        'youtubeIntegration' => $youtubeIntegration,
        'gmailActive' => $gmailActive,
        'gmailPending' => $gmailPending,
        'youtubeActive' => $youtubeActive,
        'youtubePending' => $youtubePending,
        'youtubePaused' => $youtubePaused,
        'gmailProblem' => $gmailProblem,
        'youtubeProblem' => $youtubeProblem,
        'youtubeCleanupNote' => $youtubeCleanupNote,
    ];
});

?>

@if ($embedded)
  <div>
    @include('livewire.integrations.partials._google-body')
  </div>
@else
  <x-ui.page>
    <x-ui.page.header title="Integrations" />
    @include('livewire.integrations.partials._google-body')
  </x-ui.page>
@endif
