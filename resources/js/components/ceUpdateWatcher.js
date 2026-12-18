// Watches the CE Updates page while an update runs: elapsed time, a heartbeat on
// /up, and the in-page "Neuplace is restarting" state. The server decides which
// frame is shown; this only covers what the server cannot know (app unreachable).
const HEARTBEAT_MS = 3000;
const HEARTBEAT_TIMEOUT_MS = 4000;
const GIVE_UP_AFTER_MS = 300000;
const FAILS_BEFORE_RECONNECT = 2;
const OKS_BEFORE_RETURN = 2;
const PAGE_MARKER = 'data-ce-update-root';

// Livewire's 'request' hook is global and has no component, so it is registered
// once per page load and forwards to whichever watcher is currently alive.
let hookRegistered = false;
let activeWatcher = null;

function registerRequestHook() {
    if (hookRegistered || !window.Livewire) {
        return;
    }

    hookRegistered = true;

    window.Livewire.hook('request', ({ fail }) => {
        fail(({ status, preventDefault }) => {
            if (!activeWatcher || !activeWatcher.updating) {
                return;
            }

            if (status === 419) {
                preventDefault();
                window.location.reload();

                return;
            }

            if (status === 0 || status >= 500) {
                preventDefault();
                activeWatcher.startReconnect();
            }
        });
    });
}

export default function ceUpdateWatcher() {
    return {
        updating: false,
        elapsedBase: null,
        elapsedSyncedAt: 0,
        elapsed: '',
        reconnecting: false,
        timedOut: false,
        countdown: 0,

        _heartbeat: null,
        _ticker: null,
        _observer: null,
        _fails: 0,
        _oks: 0,
        _reconnectSince: null,
        _nextBeatAt: 0,
        _returning: false,
        _reloadTimer: null,

        init() {
            activeWatcher = this;
            registerRequestHook();

            this.readFlags();

            this._observer = new MutationObserver(() => this.readFlags());
            this._observer.observe(this.$el, {
                attributes: true,
                attributeFilter: ['data-updating', 'data-elapsed-seconds'],
            });

            this._ticker = setInterval(() => this.tick(), 1000);
            this.tick();
        },

        destroy() {
            if (activeWatcher === this) {
                activeWatcher = null;
            }

            window.__ceUpdateInProgress = false;

            this._observer?.disconnect();
            this._observer = null;
            this.stopHeartbeat();

            if (this._ticker) {
                clearInterval(this._ticker);
                this._ticker = null;
            }

            if (this._reloadTimer) {
                clearTimeout(this._reloadTimer);
                this._reloadTimer = null;
            }
        },

        readFlags() {
            // The server sends elapsed seconds; the browser clock is never compared with the server's.
            const elapsed = parseInt(this.$el.dataset.elapsedSeconds || '', 10);
            this.elapsedBase = Number.isFinite(elapsed) ? elapsed : null;
            this.elapsedSyncedAt = Date.now();

            const updating = this.$el.dataset.updating === 'true';

            if (updating === this.updating) {
                return;
            }

            this.updating = updating;

            // echo.js reads this to skip its own reconnect toast and page reload.
            window.__ceUpdateInProgress = updating;

            if (updating) {
                this.startHeartbeat();
            } else if (!this.reconnecting) {
                this.stopHeartbeat();
            }
        },

        startHeartbeat() {
            if (this._heartbeat) {
                return;
            }

            this._fails = 0;
            this._oks = 0;
            this.scheduleBeat(HEARTBEAT_MS);
        },

        stopHeartbeat() {
            if (this._heartbeat) {
                clearTimeout(this._heartbeat);
                this._heartbeat = null;
            }
        },

        scheduleBeat(delay) {
            this._nextBeatAt = Date.now() + delay;
            this._heartbeat = setTimeout(() => this.beat(), delay);
        },

        async beat() {
            this._heartbeat = null;

            const ok = await this.probe('/up');

            if (!this._ticker) {
                return; // destroyed while waiting
            }

            if (ok) {
                this._fails = 0;
                this.onHealthy();
            } else {
                this._oks = 0;
                this._fails += 1;

                if (!this.reconnecting && this._fails >= FAILS_BEFORE_RECONNECT) {
                    this.startReconnect();
                }
            }

            if (this.updating || this.reconnecting) {
                this.scheduleBeat(HEARTBEAT_MS);
            }
        },

        async probe(url) {
            const controller = new AbortController();
            const timer = setTimeout(() => controller.abort(), HEARTBEAT_TIMEOUT_MS);

            try {
                const res = await fetch(url, {
                    cache: 'no-store',
                    credentials: 'same-origin',
                    signal: controller.signal,
                });

                return res.ok;
            } catch (_) {
                return false;
            } finally {
                clearTimeout(timer);
            }
        },

        startReconnect() {
            if (this.reconnecting) {
                return;
            }

            this.reconnecting = true;
            this.timedOut = false;
            this._oks = 0;
            this._reconnectSince = Date.now();

            // Livewire polling would only produce errors while the app is away.
            this.$refs.poller?.remove();

            if (!this._heartbeat) {
                this.scheduleBeat(HEARTBEAT_MS);
            }
        },

        onHealthy() {
            if (!this.reconnecting || this._returning) {
                return;
            }

            this._oks += 1;

            if (this._oks >= OKS_BEFORE_RETURN) {
                this.confirmReturn();
            }
        },

        // /up turns green before the app has been stable for long, so the page
        // itself must also answer with the Updates screen before we reload.
        async confirmReturn() {
            this._returning = true;

            try {
                const res = await fetch(window.location.href, {
                    cache: 'no-store',
                    credentials: 'same-origin',
                });

                if (res.status === 419) {
                    window.location.reload();

                    return;
                }

                const html = res.ok ? await res.text() : '';

                if (res.ok && html.includes(PAGE_MARKER)) {
                    this._reloadTimer = setTimeout(() => window.location.reload(), 2000);

                    return;
                }

                if (res.ok) {
                    // A healthy app answering with another page (for example the login page): one plain reload.
                    this._reloadTimer = setTimeout(() => window.location.reload(), 500);

                    return;
                }
            } catch (_) {
                // Still flapping; keep waiting.
            }

            this._oks = 0;
            this._returning = false;
        },

        tick() {
            if (this.elapsedBase !== null) {
                const seconds = this.elapsedBase + Math.max(0, Math.floor((Date.now() - this.elapsedSyncedAt) / 1000));
                const minutes = Math.floor(seconds / 60);
                this.elapsed = `${minutes}:${String(seconds % 60).padStart(2, '0')}`;
            } else {
                this.elapsed = '';
            }

            if (this.reconnecting) {
                this.countdown = Math.max(0, Math.ceil((this._nextBeatAt - Date.now()) / 1000));

                if (!this.timedOut && Date.now() - this._reconnectSince >= GIVE_UP_AFTER_MS) {
                    this.timedOut = true;
                }
            }
        },

        reload() {
            window.location.reload();
        },
    };
}
