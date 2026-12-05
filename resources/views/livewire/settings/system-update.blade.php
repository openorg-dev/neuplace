@php
  $status = $this->status;
  $statusState = $status['state'] ?? null;
  $latest = $this->latestRelease;
  $imageRepo = (string) config('neuplace.ce.image', 'ghcr.io/openorg-dev/neuplace-ce');
@endphp

<section
  class="w-full relative space-y-6"
  x-data="{
    reconnecting: false,
    timedOut: false,
    _pollTimer: null,
    init() {
      // Livewire's 'request' hook is global and carries no component, so it is
      // registered once per page load and acts only while an update is active.
      window.__ceStartReconnect = () => this.startReconnect();
      if (!window.__ceRequestHookRegistered && window.Livewire) {
        window.__ceRequestHookRegistered = true;
        Livewire.hook('request', ({ fail }) => {
          fail(({ status, preventDefault }) => {
            if (!window.__ceUpdateInProgress || !window.__ceStartReconnect) return;
            if (status === 0 || status >= 500) {
              preventDefault();
              window.__ceStartReconnect();
            }
          });
        });
      }
    },
    destroy() {
      window.__ceUpdateInProgress = false;
      window.__ceStartReconnect = null;
      if (this._pollTimer) {
        clearTimeout(this._pollTimer);
        this._pollTimer = null;
      }
    },
    startReconnect() {
      if (this.reconnecting) return;
      this.reconnecting = true;
      this.timedOut = false;
      this.$refs.poller?.remove();
      const startedAt = Date.now();
      const scheduleNext = () => {
        if (Date.now() - startedAt >= 300000) {
          this.timedOut = true;
          return;
        }
        this._pollTimer = setTimeout(checkHealth, 3000);
      };
      const checkHealth = async () => {
        try {
          const res = await fetch('/up', { cache: 'no-store' });
          if (res.ok) {
            this._pollTimer = setTimeout(() => window.location.reload(), 5000);
            return;
          }
        } catch (_) {
          // App still restarting; wait for next 3s tick or 5-minute timeout.
        }
        scheduleNext();
      };
      checkHealth();
    },
  }"
>
  <div
    class="hidden"
    wire:key="ce-update-flag-{{ $this->isActive ? 'active' : 'idle' }}"
    x-init="window.__ceUpdateInProgress = {{ $this->isActive ? 'true' : 'false' }}"
  ></div>

  @if ($this->isActive)
    <div x-ref="poller" wire:poll.2s.visible="refreshStatus" class="hidden"></div>
  @endif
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
              variant="ghost"
              href="{{ $this->safeNotesUrl }}"
              target="_blank"
              rel="noopener noreferrer"
            >
              Release notes
            </flux:button>
          @endif

          <flux:button size="sm" variant="ghost" wire:click="refreshStatus" :loading="false">
            <x-phosphor-arrow-clockwise class="size-4 mr-2" />
            Refresh
          </flux:button>

          <flux:button size="sm" variant="ghost" wire:click="checkNow">
            Check now
          </flux:button>

          @if ($this->updateAvailable && $latest && ! $this->isActive)
            <flux:button
              size="sm"
              variant="primary"
              wire:click="triggerUpdate"
              wire:confirm="Update to {{ $latest['version'] }}? A MySQL backup will be created before restarting app services. Database migrations are not rolled back automatically."
            >
              Update to {{ $latest['version'] }}
            </flux:button>
          @endif
        </div>
      </x-slot:action>
    </x-ui.settings.row>
  </x-ui.settings.card>

  @if ($errorMessage)
    <x-ui.settings.card type="danger">
      <x-ui.settings.row title="Update error" :description="$errorMessage" type="danger" />
    </x-ui.settings.card>
  @endif

  @if ($flashMessage)
    <x-ui.settings.card type="success">
      <x-ui.settings.row title="Update notice" :description="$flashMessage" type="success" />
    </x-ui.settings.card>
  @endif

  @if ($this->isActive)
    <div x-show="reconnecting && !timedOut" x-cloak>
      <x-ui.settings.card type="warning">
        <x-ui.settings.row
          title="Restarting services…"
          description="Waiting for the application to come back online. This page will reload automatically."
          type="warning"
        >
          <x-slot:action>
            <x-phosphor-circle-notch class="size-4 animate-spin text-amber-400" aria-hidden="true" />
          </x-slot:action>
        </x-ui.settings.row>
      </x-ui.settings.card>
    </div>

    <div x-show="reconnecting && timedOut" x-cloak>
      <x-ui.settings.card type="danger">
        <x-ui.settings.row
          title="Restarting services…"
          description="The app has not come back yet — check `docker compose ps` / logs"
          type="danger"
        >
          <x-slot:action>
            <flux:button size="sm" variant="ghost" x-on:click="window.location.reload()">
              Reload
            </flux:button>
          </x-slot:action>
        </x-ui.settings.row>
      </x-ui.settings.card>
    </div>
  @endif

  @if ($this->isPendingRequest && ! in_array($statusState, ['verifying', 'backing_up', 'pulling', 'migrating', 'healthcheck'], true))
    <div @if ($this->isActive) x-show="!reconnecting" @endif>
      <x-ui.settings.card type="warning">
        <x-ui.settings.row
          title="Update queued"
          description="Waiting for the updater container to pick up the request."
          type="warning"
        >
          <x-slot:action>
            <x-phosphor-circle-notch class="size-4 animate-spin text-amber-400" aria-hidden="true" />
          </x-slot:action>
        </x-ui.settings.row>
      </x-ui.settings.card>
    </div>
  @elseif ($status)
    @php
      $cardType = match ($statusState) {
          'succeeded' => 'success',
          'rolled_back', 'failed', 'rejected' => 'danger',
          default => 'warning',
      };
      $statusTitle = match ($statusState) {
          'pending' => 'Update queued',
          'verifying' => 'Verifying manifest and Cosign signature',
          'backing_up' => 'Creating pre-update MySQL backup',
          'pulling' => 'Pulling verified container image',
          'migrating' => 'Running database migrations',
          'healthcheck' => 'Checking application health',
          'succeeded' => 'Update completed',
          'rolled_back' => 'Update rolled back',
          'rejected' => 'Update rejected',
          'failed' => 'Update failed',
          default => 'Updater status',
      };
    @endphp

    <div @if ($this->isActive) x-show="!reconnecting" @endif>
      <x-ui.settings.card :type="$cardType">
        <x-ui.settings.row
          :title="$statusTitle"
          :description="$status['message'] ?? ('State: ' . $statusState)"
          :type="$cardType === 'warning' ? 'warning' : ($cardType === 'danger' ? 'danger' : 'success')"
        >
          <x-slot:action>
            <div class="flex items-center gap-2">
              @if ($this->isActive)
                <x-phosphor-circle-notch data-ce-step-spinner class="size-4 animate-spin text-amber-400" aria-hidden="true" />
              @endif
              @if (! empty($status['target_version']))
                <flux:badge size="sm" color="zinc">{{ $status['target_version'] }}</flux:badge>
              @endif
            </div>
          </x-slot:action>
        </x-ui.settings.row>

        @if (in_array($statusState, ['rolled_back', 'failed'], true))
          <x-ui.settings.row
            title="Database recovery note"
            description="Database migrations are not rolled back automatically; if issues persist, keep the previous image and restore the pre-update backup from the backups volume{{ ! empty($status['backup_file']) ? ' (' . $status['backup_file'] . ')' : '' }}."
            type="warning"
          />
        @endif
      </x-ui.settings.card>
    </div>
  @endif

  <x-ui.settings.card>
    <x-slot:header>Manual update &amp; restore (CLI)</x-slot:header>
    <x-slot:description>
      Always available without enabling the updater container. Backups are stored in the <code>backups</code> volume; migrations are never rolled back automatically.
    </x-slot:description>

    <div class="p-4 space-y-2 text-xs font-mono text-zinc-300 overflow-x-auto">
      <div># 1. Back up MySQL before updating</div>
      <div>docker compose exec mysql sh -c 'mysqldump -u root -p"$MYSQL_ROOT_PASSWORD" --single-transaction "$MYSQL_DATABASE"' | gzip &gt; backup.sql.gz</div>
      <div class="pt-2"># 2. Set digest-pinned NEUPLACE_VERSION in .env (from latest.json), then pull &amp; apply</div>
      <div>docker compose pull app &amp;&amp; docker compose run --rm --no-deps migrate &amp;&amp; docker compose up -d --no-deps app worker scheduler reverb</div>
      <div class="pt-2"># Image repository: {{ $imageRepo }}</div>
    </div>
  </x-ui.settings.card>
</section>
