// Media screen remote: when enabled (per browser), YouTube links clicked in the
// reader iframe are sent to the user's /media screen instead of a new tab.
// Scoped per user so a new account in the same browser starts disabled.
const STORAGE_KEY = () =>
    `neuplace.mediaScreen.enabled.${document.querySelector('meta[name="user-id"]')?.content ?? "guest"}`;

function readEnabled() {
    try {
        return localStorage.getItem(STORAGE_KEY()) === "1";
    } catch {
        return false;
    }
}

export default function mediaScreenStore() {
    const store = {
        get available() {
            return (
                document.querySelector('meta[name="media-screen"]')?.content === "1"
            );
        },
        get userId() {
            return document.querySelector('meta[name="user-id"]')?.content;
        },
        enabled:
            document.querySelector('meta[name="media-screen"]')?.content === "1" &&
            readEnabled(),
        iframes: new Set(),
        videoItems: {},
        status: "idle",
        override: false,
        screenOnline: false,
        screenChecked: false,
        checkTimeout: null,
        lastSeen: 0,
        statusTimeout: null,
        ackTimeout: null,
        pendingVideoId: null,
        pendingRequestId: null,
        listenersSetup: false,
        activeUserId: null,
        staleInterval: null,

        init() {
            this.setupListeners();
            document.addEventListener("livewire:navigated", () => {
                this.enabled = this.available && readEnabled();
                this.setupListeners();
            });
        },

        setScreenOnline(online) {
            if (this.screenOnline === online) return;
            this.screenOnline = online;
            this.iframes.forEach((iframe) => {
                if (iframe.isConnected) this.announce(iframe);
                else this.iframes.delete(iframe);
            });
        },

        ensureScreenChecked() {
            if (this.screenChecked || this.checkTimeout) return;
            this.checkTimeout = setTimeout(() => {
                this.screenChecked = true;
                this.checkTimeout = null;
            }, 3000);
        },

        ping() {
            if (!this.enabled || !this.available) return;
            this.ensureScreenChecked();
            const uid = this.userId;
            if (uid && window.Echo) {
                window.Echo.private(`user.${uid}`).whisper("media-ping", {});
            }
        },

        setupListeners() {
            if (!this.enabled || !this.available) return;
            this.ensureScreenChecked();
            const uid = this.userId;
            if (!uid || !window.Echo) return;

            if (this.listenersSetup) {
                if (this.activeUserId === uid) return;
                if (this.activeUserId) {
                    const oldChannel = window.Echo.private(
                        `user.${this.activeUserId}`,
                    );
                    oldChannel.stopListeningForWhisper("media-ack");
                    oldChannel.stopListeningForWhisper("media-online");
                    oldChannel.stopListeningForWhisper("media-offline");
                }
                this.listenersSetup = false;
                this.activeUserId = null;
                this.screenOnline = false;
                this.screenChecked = false;
            }

            this.listenersSetup = true;
            this.activeUserId = uid;
            const channel = window.Echo.private(`user.${uid}`);

            channel.listenForWhisper("media-ack", (e) => {
                if (
                    this.status === "sending" &&
                    e?.requestId &&
                    e.requestId === this.pendingRequestId
                ) {
                    if (this.ackTimeout) {
                        clearTimeout(this.ackTimeout);
                        this.ackTimeout = null;
                    }
                    this.status = "sent";
                    this.pendingRequestId = null;
                    this.pendingVideoId = null;
                    if (this.statusTimeout) {
                        clearTimeout(this.statusTimeout);
                    }
                    this.statusTimeout = setTimeout(() => {
                        this.status = "idle";
                    }, 2500);
                }
            });

            channel.listenForWhisper("media-online", () => {
                this.lastSeen = Date.now();
                this.screenChecked = true;
                if (this.checkTimeout) {
                    clearTimeout(this.checkTimeout);
                    this.checkTimeout = null;
                }
                this.setScreenOnline(true);
            });

            channel.listenForWhisper("media-offline", () => {
                this.lastSeen = 0;
                this.ping();
            });

            if (!this.staleInterval) {
                this.staleInterval = setInterval(() => {
                    if (this.screenOnline && Date.now() - this.lastSeen > 25000) {
                        this.setScreenOnline(false);
                    }
                }, 5000);
            }

            channel.subscribed(() => this.ping());
            if (channel.subscription?.subscribed) {
                this.ping();
            }
        },

        toggle() {
            this.enabled = !this.enabled;
            try {
                localStorage.setItem(STORAGE_KEY(), this.enabled ? "1" : "0");
            } catch {
                // Storage blocked: the setting lasts for this page only.
            }
            if (this.enabled) {
                this.setupListeners();
                this.ping();
            } else {
                if (this.ackTimeout) {
                    clearTimeout(this.ackTimeout);
                    this.ackTimeout = null;
                }
                if (this.statusTimeout) {
                    clearTimeout(this.statusTimeout);
                    this.statusTimeout = null;
                }
                this.status = "idle";
                this.pendingVideoId = null;
                this.pendingRequestId = null;
            }
            this.iframes.forEach((iframe) => {
                if (iframe.isConnected) this.announce(iframe);
                else this.iframes.delete(iframe);
            });
        },

        toggleOverride() {
            this.override = !this.override;
            this.iframes.forEach((iframe) => {
                if (iframe.isConnected) this.announce(iframe);
                else this.iframes.delete(iframe);
            });
        },

        handleButtonClick() {
            if (this.status === "no-screen" || this.status === "failed") {
                if (this.pendingVideoId) {
                    window.open(
                        `https://www.youtube.com/watch?v=${this.pendingVideoId}`,
                        "_blank",
                        "noopener",
                    );
                }
                if (this.statusTimeout) {
                    clearTimeout(this.statusTimeout);
                    this.statusTimeout = null;
                }
                if (this.ackTimeout) {
                    clearTimeout(this.ackTimeout);
                    this.ackTimeout = null;
                }
                this.status = "idle";
                this.pendingVideoId = null;
                this.pendingRequestId = null;
                return;
            }

            this.toggleOverride();
        },

        // The reader iframe has an opaque origin, so the target must be '*'.
        // Only a boolean is sent; nothing sensitive crosses.
        announce(iframe, { reset = false } = {}) {
            if (!this.available || !iframe?.contentWindow) return;
            this.iframes.add(iframe);
            iframe.contentWindow.postMessage(
                {
                    type: "media-mode",
                    enabled: this.enabled && !this.override && this.screenOnline,
                },
                "*",
            );
        },

        async send(videoId) {
            if (!this.enabled || !/^[A-Za-z0-9_-]{11}$/.test(videoId ?? ""))
                return;
            this.setupListeners();

            if (this.statusTimeout) {
                clearTimeout(this.statusTimeout);
                this.statusTimeout = null;
            }
            if (this.ackTimeout) {
                clearTimeout(this.ackTimeout);
                this.ackTimeout = null;
            }

            const requestId = crypto.randomUUID();
            this.pendingRequestId = requestId;
            this.pendingVideoId = videoId;
            this.status = "sending";

            const token = document.querySelector(
                'meta[name="csrf-token"]',
            )?.content;
            try {
                const response = await fetch("/media/play", {
                    method: "POST",
                    headers: {
                        "Content-Type": "application/json",
                        Accept: "application/json",
                        "X-CSRF-TOKEN": token ?? "",
                    },
                    body: JSON.stringify({
                        video_id: videoId,
                        request_id: requestId,
                    }),
                });

                if (response.ok) {
                    // Keep status as 'sending' and wait up to 4s for an ack.
                    this.ackTimeout = setTimeout(() => {
                        this.ackTimeout = null;
                        if (
                            this.status === "sending" &&
                            this.pendingRequestId === requestId
                        ) {
                            this.status = "no-screen";
                            this.pendingVideoId = videoId;
                            this.pendingRequestId = null;
                            this.setScreenOnline(false);
                            if (this.statusTimeout) {
                                clearTimeout(this.statusTimeout);
                            }
                            this.statusTimeout = setTimeout(() => {
                                this.status = "idle";
                                this.pendingVideoId = null;
                            }, 8000);
                        }
                    }, 4000);
                } else {
                    if (this.pendingRequestId === requestId) {
                        this.status = "failed";
                        this.pendingVideoId = videoId;
                        this.pendingRequestId = null;
                        if (this.statusTimeout) {
                            clearTimeout(this.statusTimeout);
                        }
                        this.statusTimeout = setTimeout(() => {
                            this.status = "idle";
                            this.pendingVideoId = null;
                        }, 8000);
                    }
                }
            } catch {
                if (this.pendingRequestId === requestId) {
                    this.status = "failed";
                    this.pendingVideoId = videoId;
                    this.pendingRequestId = null;
                    if (this.statusTimeout) {
                        clearTimeout(this.statusTimeout);
                    }
                    this.statusTimeout = setTimeout(() => {
                        this.status = "idle";
                        this.pendingVideoId = null;
                    }, 8000);
                }
            }
        },
    };

    return store;
}
