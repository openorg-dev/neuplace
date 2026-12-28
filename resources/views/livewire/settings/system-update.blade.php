@php
  $frame = $this->frame;
  $status = $this->status;
  $latest = $this->latestRelease;
  $current = $this->currentVersion;
  $target = (string) ($status['target_version'] ?? '');
  $stepIndex = $this->stepIndex;
  $isUpdating = $this->isUpdating;
  $startedAt = $this->runStartedAt;
  $elapsedSeconds = $startedAt !== null ? max(0, now()->getTimestamp() - $startedAt) : null;
  $imageRepo = (string) config('neuplace.ce.image', 'ghcr.io/openorg-dev/neuplace-ce');

  $steps = [
      'Checking the release',
      'Backing up',
      'Downloading',
      'Updating the database',
      'Restarting',
      'Checking everything works',
  ];

  $tookText = null;
  if ($this->tookSeconds !== null) {
      $minutes = max(1, (int) round($this->tookSeconds / 60));
      $tookText = 'Took '.$minutes.' '.($minutes === 1 ? 'minute' : 'minutes').'.';
  }

  $details = filled($status['message'] ?? null) ? 'Details: '.$status['message'] : null;
  $recoveryNote = 'If something looks off, restore the backup from the manual steps below.';

  // type, title, description, spinner, action (retry|check|notes|null), note, details, code block
  $area = match (true) {
      $frame === 'up_to_date' => ['success', 'You are on the latest version', "Neuplace {$current} is up to date.", false, null, null, null, false],
      $frame === 'available' => ['default', "Neuplace {$latest['version']} is ready", 'We back up your data first.', false, null, null, null, false],
      $frame === 'starting' => ['warning', 'Starting…', 'The first step begins in a few seconds.', true, null, null, null, false],
      $frame === 'not_responding' => ['danger', 'Updater is not responding', ($this->isStalled ? 'The updater stopped reporting progress. The updater container may be stopped.' : 'Nothing started after 30 seconds. The updater container may be stopped.'), false, 'retry', 'Restart it on the server, then try again:', null, true],
      $stepIndex !== null => ['warning', "Updating to {$target}", 'Step '.($stepIndex + 1).' of 6', true, null, null, null, false],
      $frame === 'done' => ['success', "Updated to {$target}", $tookText ?? "Neuplace is now on {$target}.", false, ($target === ($latest['version'] ?? null) && $this->safeNotesUrl) ? 'notes' : null, null, null, false],
      $frame === 'rejected' => ['danger', 'The updater refused this update', "The release could not be verified, so nothing was changed. Neuplace is still on {$current}.", false, 'retry', null, $details, false],
      $frame === 'failed' => ['danger', 'The update failed', "Something went wrong during the update. Neuplace is still on {$current}.", false, 'retry', $recoveryNote, $details, false],
      $frame === 'rolled_back' => ['danger', 'The update was undone', "The new version did not start, so Neuplace went back to {$current}. Your data was backed up first.", false, 'retry', $recoveryNote, $details, false],
      $frame === 'check_failed' => ['danger', 'Could not check for updates', 'Neuplace could not reach the release server. Your current version is unchanged.', false, 'check', null, null, false],
      $frame === 'error' => ['danger', 'Could not start the update', $errorMessage, false, null, null, null, false],
      default => null,
  };

  $upNote = match (true) {
      $stepIndex !== null && $stepIndex <= 2 => 'Neuplace may be unreachable for a minute while it restarts. This page reconnects on its own. You can leave it open.',
      $stepIndex === 3 => 'Neuplace may be unreachable for a minute while it restarts. This page reconnects on its own.',
      default => null,
  };
@endphp

<section
  class="w-full relative space-y-10"
  x-data="ceUpdateWatcher"
  data-ce-update-root
  data-updating="{{ $isUpdating ? 'true' : 'false' }}"
  data-elapsed-seconds="{{ $elapsedSeconds ?? '' }}"
>
  @if ($this->isActive || $frame === 'not_responding')
    <div x-ref="poller" wire:poll.2s.visible="refreshStatus" class="hidden"></div>
  @endif

  <div class="relative space-y-10">
  <x-ui.settings.card>
    <x-ui.settings.row
      title="Installed version"
      description="Running container build metadata (commit: {{ $this->currentCommit }})."
    >
      <x-slot:action>
        <div class="flex items-center gap-2">
          <flux:badge size="sm" color="zinc">{{ $this->currentVersion }}</flux:badge>
        </div>
      </x-slot:action>
    </x-ui.settings.row>

    <x-ui.settings.row
      title="Latest CE release"
      :description="$latest ? ('Last checked: ' . ($latest['checked_at'] ?: 'unknown')) : 'Release manifest has not been fetched yet.'"
    >
      <x-slot:titleSuffix>
        @if ($this->updateAvailable && $latest)
          <flux:badge size="sm" color="blue">{{ $latest['version'] }} available</flux:badge>
        @endif
      </x-slot:titleSuffix>

      <x-slot:action>
        <div class="flex flex-wrap items-center justify-end gap-2">
          @if ($this->safeNotesUrl)
            <flux:button
              size="sm"
              variant="filled"
              href="{{ $this->safeNotesUrl }}"
              target="_blank"
              rel="noopener noreferrer"
            >
              Release notes
            </flux:button>
          @endif

          @if (! $this->isActive)
            <flux:button size="sm" variant="filled" wire:click="refreshStatus" :loading="false">
              <x-phosphor-arrow-clockwise class="size-4 mr-2" />
              Refresh
            </flux:button>
          @endif

          <flux:button size="sm" variant="filled" wire:click="checkNow" :disabled="$this->isActive">
            Check now
          </flux:button>

          @if ($this->updateAvailable && $latest && ! $this->isActive)
            <flux:modal.trigger name="confirm-update">
              <flux:button size="sm" variant="primary">
                Update to {{ $latest['version'] }}
              </flux:button>
            </flux:modal.trigger>
          @endif
        </div>
      </x-slot:action>
    </x-ui.settings.row>
  </x-ui.settings.card>

  @if ($area)
    <div @if ($isUpdating) x-show="!(reconnecting && timedOut)" @endif>
      <x-ui.settings.card :type="$area[0]">
        <x-ui.settings.row :title="$area[1]" :description="$area[2]" :type="$area[0]">
          <x-slot:action>
            @if ($area[3])
              <x-phosphor-circle-notch class="size-4 animate-spin text-amber-400" aria-hidden="true" />
            @endif
            @if ($area[4] === 'retry')
              <flux:button size="sm" variant="primary" wire:click="tryAgain">Try again</flux:button>
            @elseif ($area[4] === 'check')
              <flux:button size="sm" variant="filled" wire:click="checkNow">Check again</flux:button>
            @elseif ($area[4] === 'notes')
              <flux:button size="sm" variant="filled" href="{{ $this->safeNotesUrl }}" target="_blank" rel="noopener noreferrer">
                What is new
              </flux:button>
            @endif
          </x-slot:action>
        </x-ui.settings.row>

        @if ($stepIndex !== null || $area[5] || $area[6] || $area[7] || $this->retryMessage)
          <div class="px-6 py-4 space-y-4">
            @if ($stepIndex !== null)
              <ul class="space-y-2">
                @foreach ($steps as $i => $label)
                  <li
                    @class([
                        'flex items-center gap-4',
                        'text-amber-300 font-medium' => $i === $stepIndex,
                        'text-zinc-400' => $i < $stepIndex,
                        'text-zinc-500' => $i > $stepIndex,
                    ])
                    @if ($i === $stepIndex) aria-current="step" @endif
                  >
                    <span class="flex size-6 shrink-0 items-center justify-center">
                      @if ($i < $stepIndex)
                        <x-phosphor-check-circle-fill class="size-6 text-emerald-400" aria-hidden="true" />
                      @elseif ($i === $stepIndex)
                        <x-phosphor-circle-notch class="size-6 animate-spin text-amber-400" aria-hidden="true" />
                      @else
                        <x-phosphor-circle class="size-6" aria-hidden="true" />
                      @endif
                    </span>
                    <span>{{ $label }}</span>
                  </li>
                @endforeach
              </ul>

              <div class="flex justify-between gap-4">
                <flux:text variant="subtle">
                  @if ($elapsedSeconds !== null)
                    <span x-text="elapsed ? 'Elapsed ' + elapsed : ''"></span>
                  @endif
                </flux:text>
                <flux:text variant="subtle">Usually 5 to 10 minutes</flux:text>
              </div>
            @endif

            @if ($upNote)
              <flux:text>{{ $upNote }}</flux:text>
            @endif

            @if ($area[5])
              <flux:text>{{ $area[5] }}</flux:text>
            @endif

            @if ($area[7])
              <div class="rounded-lg bg-black/25 px-4 py-2 text-sm font-mono text-zinc-300">docker compose restart updater</div>
            @endif

            @if ($area[6])
              <div class="rounded-lg bg-black/25 px-4 py-2 text-sm font-mono text-zinc-300 break-words">{{ $area[6] }}</div>
            @endif

            @if ($this->retryMessage)
              <flux:text>{{ $this->retryMessage }}</flux:text>
            @endif
          </div>
        @endif
      </x-ui.settings.card>
    </div>
  @endif

  @if ($isUpdating)
    <div x-show="reconnecting && timedOut" x-cloak>
      <x-ui.settings.card type="danger">
        <x-ui.settings.row
          title="Neuplace is taking longer than expected"
          description="It has not answered for 5 minutes. The update may still be running."
          type="danger"
        >
          <x-slot:action>
            <flux:button size="sm" variant="filled" x-on:click="reload()">Reload</flux:button>
          </x-slot:action>
        </x-ui.settings.row>
        <div class="px-6 py-4">
          <flux:text>Wait a little and reload. If it stays down, open the manual steps below or check the server logs.</flux:text>
        </div>
      </x-ui.settings.card>
    </div>

    <div
      x-show="reconnecting && !timedOut"
      x-cloak
      class="absolute inset-0 z-10 flex items-center justify-center rounded-[20px] bg-zinc-950/80"
    >
      <div class="max-w-sm space-y-2 rounded-2xl bg-zinc-900 px-8 py-8 text-center">
        <x-phosphor-circle-notch class="mx-auto size-6 animate-spin text-amber-400" aria-hidden="true" />
        <flux:heading>Neuplace is restarting</flux:heading>
        <flux:text>This takes a moment. We will bring you back automatically.</flux:text>
        <flux:text variant="subtle">Trying again in <span x-text="countdown"></span> s</flux:text>
      </div>
    </div>
  @endif
  </div>

  @if ($this->updateAvailable && $latest && ! $this->isActive)
    <flux:modal name="confirm-update" class="w-[calc(100vw-2rem)] max-w-md">
      <div class="space-y-6">
        <div class="space-y-2">
          <flux:heading size="lg">Update to {{ $latest['version'] }}?</flux:heading>
          <flux:text>We back up your data first. Neuplace restarts and may be unreachable for a few minutes.</flux:text>
        </div>
        <div class="flex justify-end gap-2">
          <flux:modal.close>
            <flux:button variant="ghost">Cancel</flux:button>
          </flux:modal.close>
          <flux:modal.close>
            <flux:button variant="primary" wire:click="triggerUpdate">Update</flux:button>
          </flux:modal.close>
        </div>
      </div>
    </flux:modal>
  @endif

  <x-ui.settings.card>
    <x-slot:header>Manual update &amp; restore (CLI)</x-slot:header>
    <x-slot:description>
      Always available without enabling the updater container. Backups are stored in the <code>backups</code> volume; migrations are never rolled back automatically.
    </x-slot:description>

    <div class="px-6 py-4 space-y-2 text-sm font-mono text-zinc-300 overflow-x-auto">
      <div># 1. Back up MySQL before updating</div>
      <div>docker compose exec mysql sh -c 'mysqldump -u root -p"$MYSQL_ROOT_PASSWORD" --single-transaction "$MYSQL_DATABASE"' | gzip &gt; backup.sql.gz</div>
      <div class="pt-2"># 2. Set digest-pinned NEUPLACE_VERSION in .env (from latest.json), then pull &amp; apply</div>
      <div>docker compose pull app &amp;&amp; docker compose run --rm --no-deps migrate &amp;&amp; docker compose up -d --no-deps app worker scheduler reverb</div>
      <div class="pt-2"># Image repository: {{ $imageRepo }}</div>
    </div>
  </x-ui.settings.card>
</section>
