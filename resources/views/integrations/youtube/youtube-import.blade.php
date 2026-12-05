<x-integrations.retro-styles />

<x-layouts.blank :title="__('Integrations')">
  <div class="flex items-center justify-center min-h-screen bg-zinc-50 dark:bg-black px-6">
    <div class="flex w-full max-w-md flex-col gap-2">
        <div id="animation-container" class="flex justify-center items-center overflow-visible">
            <svg viewBox="0 0 400 180" class="w-full max-w-[160px] mx-auto text-zinc-400 fill-current  overflow-visible">
              <defs>
                <linearGradient id="globeGrad" x1="0%" y1="0%" x2="100%" y2="100%">
                  <stop offset="0%" style="stop-color:#0d9488" />
                  <stop offset="100%" style="stop-color:#0f766e" />
                </linearGradient>
              </defs>

              <g transform="translate(0, 10)">
                <!-- 💻 RETRO COMPUTER (Now on Left) -->
                <g transform="translate(80, 83) scale(1.2)">
                  <g>
                    <circle cx="0" cy="45" r="30" class="text-zinc-800/10 dark:text-black/30 fill-current" transform="scale(1, 0.2)" />
                    <rect x="-28" y="-25" width="56" height="42" class="text-zinc-200 dark:text-zinc-400 fill-current" rx="4" />
                    <rect x="-24" y="-21" width="48" height="34" class="text-zinc-300 dark:text-zinc-500 fill-current" rx="2" />
                    <foreignObject x="-22" y="-19" width="44" height="30">
                      <div xmlns="http://www.w3.org/1999/xhtml" class="w-full h-full bg-zinc-900 rounded-sm crt-screen">
                        <div class="scanline"></div>
                        <div class="flex flex-col items-center justify-center h-full space-y-1">
                          <div class="w-6 h-1 bg-teal-500/40 rounded-full"></div>
                          <div class="w-8 h-1 bg-teal-500/60 rounded-full"></div>
                          <div class="w-4 h-1 bg-teal-500/20 rounded-full"></div>
                        </div>
                      </div>
                    </foreignObject>
                    <rect x="-32" y="18" width="64" height="22" class="text-zinc-200 dark:text-zinc-400 fill-current" rx="2" />
                    <rect x="-28" y="24" width="12" height="4" class="text-zinc-400/40 dark:text-zinc-500/60 fill-current" rx="1" />
                    <circle cx="20" cy="30" r="1.5" class="text-emerald-400 fill-current animate-pulse" />
                    <circle cx="25" cy="30" r="1.5" class="text-teal-400 fill-current animate-pulse" style="animation-delay: 0.5s" />
                  </g>
                </g>

                <!-- 📡 CONNECTION DOTS -->
                <g transform="translate(200, 90)">
                  <rect x="-40" y="-2" width="8" height="8" class="text-teal-400 fill-current blink-dot" rx="1" />
                  <rect x="0" y="-2" width="8" height="8" class="text-teal-400 fill-current blink-dot" rx="1" transform="translate(-2, 0)" />
                  <rect x="40" y="-2" width="8" height="8" class="text-teal-400 fill-current blink-dot" rx="1" transform="translate(-4, 0)" />
                </g>

                <!-- 🌍 THE WORLD (Now on Right) -->
                <g class="world" transform="translate(320, 90) scale(1.25)">
                  <circle cx="0" cy="0" r="32" class="text-zinc-800/10 dark:text-black/20 fill-current" transform="translate(4, 4)" />
                  <circle cx="0" cy="0" r="30" style="fill: url(#globeGrad); opacity: 0.8" />
                  <g class="opacity-30">
                    <ellipse cx="0" cy="0" rx="30" ry="10" fill="none" class="stroke-teal-200/50" stroke-width="0.5" />
                    <ellipse cx="0" cy="0" rx="10" ry="30" fill="none" class="stroke-teal-200/50" stroke-width="0.5" />
                    <circle cx="0" cy="0" r="30" fill="none" class="stroke-teal-200" stroke-width="1" />
                  </g>
                  <g>
                    <rect x="-15" y="-10" width="12" height="8" class="text-emerald-400/60 fill-current" rx="2" />
                    <rect x="5" y="5" width="15" height="10" class="text-emerald-500/60 fill-current" rx="3" />
                    <rect x="-10" y="12" width="8" height="6" class="text-emerald-300/60 fill-current" rx="1" />
                  </g>
                </g>
              </g>
            </svg>
        </div>

        <!-- Connection Status -->
        <div class="mb-4 flex justify-center items-center gap-2 text-emerald-500 font-mono">
          <flux:text class="text-emerald-500">CONNECTED: {{ auth()->user()->email }}</flux:text>
        </div>

      <x-ui.settings.card type="onboarding">
        <x-slot:header>YouTube integration</x-slot:header>
        <x-slot:description>Syncing your YouTube subscriptions.</x-slot:description>

        <div id="error-actions" class="hidden px-6 py-4 transition-opacity duration-300">
          <flux:button size="sm" href="{{ route('updates.index') }}" variant="primary"
            class="w-full justify-center">
            Go to Dashboard
          </flux:button>
        </div>

        <!-- Terminal Container (Visible Immediately) -->
        <div id="terminal-container" class="px-6 py-4 transition-opacity duration-500">
            <div class="flex items-center mb-4">
              <flux:heading class="sync-text font-mono text-zinc-300" size="lg">
                <span class="text-zinc-500">></span> <span id="terminal-status">connecting...</span><span class="dots"></span>
              </flux:heading>
            </div>

            <!-- Dynamic Content Wrapper -->
            <div class="flex-1 flex flex-col">

          <!-- Progress Bar Area -->
          <div id="progress-container" class="space-y-4 opacity-0 transition-opacity duration-500 mt-auto pt-6">
            <div class="h-2 w-full bg-zinc-100 dark:bg-zinc-700 rounded-full overflow-hidden">
              <div id="progress-bar"
                class="h-full bg-linear-to-r from-teal-400 to-teal-600 w-0 transition-all duration-300 ease-out">
              </div>
            </div>
            <div class="flex justify-end min-h-[1.25rem]">
              <flux:text id="progress-info" variant="subtle" size="xs" class="font-mono opacity-70">0 / 0
              </flux:text>
            </div>
          </div>
        </div>
        </div>

      </x-ui.settings.card>

    </div>

    <script @cspNonce>
      (function() {
        const initProcess = function() {
          const userId = @json(Auth::id());
          const statuses = ["connecting", "extracting", "processing", "finalizing"];

          const progressContainer = document.getElementById('progress-container');
          const progressBar = document.getElementById('progress-bar');
          const progressInfo = document.getElementById('progress-info');
          const terminalStatus = document.getElementById('terminal-status');

          let isExtractingFinished = false;

          console.log('Subscribing to private channel: integrations.' + userId);
          const channel = Echo.private(`integrations.${userId}`);

          channel.subscribed(() => {
            console.log('✅ Successfully subscribed to private channel!');

            function showError(message) {
              if (terminalStatus) {
                terminalStatus.innerText = 'Error: ' + message;
                terminalStatus.classList.add('text-red-500');
              }
              if (progressContainer) progressContainer.classList.add('opacity-0');
              const errorActions = document.getElementById('error-actions');
              if (errorActions) errorActions.classList.remove('hidden');
              const dots = document.querySelector('.dots');
              if (dots) dots.classList.add('hidden');

              fetch('/integrations/log-error', {
                method: 'POST',
                headers: {
                  'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                  'Accept': 'application/json',
                  'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                  message: message,
                  provider: 'YouTube'
                })
              }).catch(e => console.error('Failed to log error', e));
            }

            const urlParams = new URLSearchParams(window.location.search);
            if (urlParams.has('test') || urlParams.has('step')) {
              const targetStep = urlParams.get('step');

              if (targetStep) {
                console.log(`🧪 Jumping directly to step: ${targetStep}`);
                if (targetStep === 'fetching') {
                  updateUI('fetching', 0, 0, 15);
                } else if (targetStep === 'saving') {
                  updateUI('saving', 0, 100, 45);
                } else {
                  updateUI(targetStep, 0, 100, 100);
                }
              } else {
                console.log('🧪 Starting Full YouTube Simulation...');

                // Phase 1: Fetching
                updateUI('fetching', 0, 0, 0);
                let fakeFound = 0;
                const fetchInterval = setInterval(() => {
                  fakeFound += 50;
                  updateUI('fetching', 0, 0, fakeFound);
                }, 800);

                // Phase 2: Saving
                setTimeout(() => {
                  clearInterval(fetchInterval);
                  const totalToSave = fakeFound + 12; // Just a random total
                  let fakeSaved = 0;

                  updateUI('saving', 0, totalToSave, fakeSaved);

                  const saveInterval = setInterval(() => {
                    fakeSaved += 45;
                    if (fakeSaved > totalToSave) fakeSaved = totalToSave;
                    updateUI('saving', 0, totalToSave, fakeSaved);

                    if (fakeSaved >= totalToSave) {
                      clearInterval(saveInterval);
                      setTimeout(() => updateUI('done', 0, totalToSave, totalToSave), 800);
                    }
                  }, 400);

                }, 4000);
              }

            } else if (!window.location.search.includes('step=')) {
              console.log('🚀 Triggering YouTube sync process...');
              updateUI('fetching', 0, 0, 0);

              fetch('/integrations/youtube/sync', {
                  method: 'POST',
                  headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                    'Accept': 'application/json',
                    'Content-Type': 'application/json'
                  }
                })
                .then(response => {
                  if (!response.ok) {
                    return response.json().then(data => {
                      throw new Error(data.message || `Server error: ${response.status}`);
                    });
                  }
                })
                .catch(error => {
                  console.error('❌ Failed to trigger integration sync:', error.message);
                  showError(error.message);
                });
            }
          });

          let isDone = false;

          channel.listen('.App\\Events\\YouTubeImportProgress', (data) => {
            if (!isDone) {
              updateUI(data.status, 0, data.totalCount, data.currentCount);
            }
          });

          channel.listen('.App\\Events\\YouTubeImportCompleted', (data) => {
            console.log('🔔 Received Event:', data);
            isDone = true;
            updateUI('done', data.totalActive, data.totalImported, data.totalImported);
          });

          function updateUI(status, activeCount = 0, totalCount = 0, currentCount = 0) {
            if (status === 'fetching') {
              if (terminalStatus) terminalStatus.innerText = 'fetching channels';
              progressContainer.classList.remove('opacity-0');
              if (progressInfo) progressInfo.innerText = currentCount > 0 ? `Found ${currentCount} channels...` :
                'Connecting...';
              if (progressBar) progressBar.classList.add('animate-processing');

            } else if (status === 'saving') {
              if (terminalStatus) terminalStatus.innerText = 'saving to database';
              if (progressInfo) progressInfo.innerText = `${currentCount} / ${totalCount}`;
              if (progressBar) {
                progressBar.classList.remove('animate-processing');
                const percent = totalCount > 0 ? Math.min(100, Math.round((currentCount / totalCount) * 100)) : 0;
                progressBar.style.width = percent + '%';
              }

            } else if (status === 'done') {
              const dots = document.querySelector('.dots');

              if (progressInfo) progressInfo.innerText = `${totalCount} channels discovered`;
              if (progressBar) {
                progressBar.classList.remove('animate-processing');
                progressBar.style.width = '100%';
              }

              if (terminalStatus) {
                terminalStatus.innerText = 'All set redirecting...';
                terminalStatus.classList.add('text-teal-400');
              }
              if (dots) dots.classList.add('hidden');

              setTimeout(() => {
                window.location.href = '/updates';
              }, 1500);
            }
          }

        };

        if (document.readyState === 'loading') {
          document.addEventListener('DOMContentLoaded', initProcess);
        } else {
          initProcess();
        }
      })();
    </script>
</x-layouts.blank>
