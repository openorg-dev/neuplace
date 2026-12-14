<?php
use function Livewire\Volt\{state, on, with, layout};
use App\Models\GoogleToken;
use App\Models\Integration;
use App\Jobs\ProcessYouTubeImport;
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

    // The integration can look healthy while the Google grant no longer covers YouTube.
    $youtubeNeedsAccess = ($youtubeActive || $youtubePaused)
        && GoogleToken::where('user_id', auth()->id())->first()?->lacksYouTubeAccess();

    return [
        'gmailIntegration' => $gmailIntegration,
        'youtubeIntegration' => $youtubeIntegration,
        'gmailActive' => $gmailActive,
        'gmailPending' => $gmailPending,
        'youtubeActive' => $youtubeActive,
        'youtubePending' => $youtubePending,
        'youtubePaused' => $youtubePaused,
        'youtubeNeedsAccess' => $youtubeNeedsAccess,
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
