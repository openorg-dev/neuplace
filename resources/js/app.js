// 🛡️ Global Fallbacks for Alpine.js Detached DOM Node Evaluation
// When Livewire/Alpine morphs or clones detached child elements in the background, 
// they temporarily lose their parent scope stack, throwing ReferenceErrors. 
// Defining these properties globally on window prevents ReferenceErrors while 
// allowing active/attached components to correctly override them from their x-data scopes.
window.isDisabled = false;
window.isFavorite = false;
window.isWatched = false;
window.domain = '';
window.truncatedName = '';
window.editable = false;
window.isClosing = false;
window.showModal = false;
window.isVisible = false;
window.isSelected = false;
window.isRead = false;
window.forceRead = false;
window.isSaved = false;
window.isPenalized = false;
window.section = '';

import "./echo";

import updateListItem from "./components/updateListItem.js";
import sourceListItem from "./components/source-list-item";
import rowActions, { withRowActions } from "./components/row-actions";
import sourceMeta from "./components/sourceMeta.js";
import { SidebarNavStore } from "./stores/SidebarNavStore.js";
import favoritesSidebar from "./stores/favoritesSidebar";
import SourceStateStore from "./stores/SourceStateStore.js";
import pageHeader from "./components/pageHeader.js";
import saveToggle from "./components/saveToggle";
import aiConnectionForm from "./components/aiConnectionForm";
import ceUpdateWatcher from "./components/ceUpdateWatcher.js";
import toastCenter from "./components/toastCenter.js";
import mediaScreenStore from "./stores/mediaScreenStore.js";
import { syncUserTimezone } from "./utils/userTimezone.js";

// Inline x-data on update rows calls this while Alpine scans the DOM, so it must exist before
// Alpine starts: keep it at module top level, not inside registerAlpineComponents.
window.withRowActions = withRowActions;

if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", syncUserTimezone, { once: true });
} else {
    syncUserTimezone();
}

const registerAlpineComponents = () => {
    if (!window.Alpine) return;
    
    Alpine.plugin(updateListItem);
    Alpine.plugin(sourceListItem);
    Alpine.plugin(rowActions);
    Alpine.plugin(sourceMeta);
    Alpine.store("toastCenter", toastCenter());
    Alpine.store("mediaScreen", mediaScreenStore());

    Alpine.store("sourceState", SourceStateStore());
    // Listeners must be attached on Alpine's reactive store; attaching on the raw
    // object did not propagate `this` updates to the UI.
    Alpine.store("sourceState").setupListeners();

    /**
     * @note SidebarStore (CountStore instances) require DOM events or Livewire.dispatch, 
     * which are handled by StoreManager automatically.
     */
};

if (window.Alpine) {
    registerAlpineComponents();
} else {
    document.addEventListener("alpine:init", registerAlpineComponents);
}

//window.sidebarNavStore = new SidebarNavStore();

document.addEventListener("DOMContentLoaded", () => {
    const userId = document.querySelector('meta[name="user-id"]')?.content;

    if (!userId) {
        console.warn("⚠️ Echo listener could not be initialized: userId not found");
        return;
    }

    Echo.private(`sources.${userId}`).listen(
        ".business.email.received",
        (data) => {
            const { source_id, email_id, context, action } = data;

            if (action === "new_update_received") {
                Alpine.store('sourceState').incrementCount(source_id);
            }

                // 2. Update SidebarNavStore (increment updatesCount)
                // if (window.sidebarStore) {
                //     window.sidebarStore.incrementUpdates();

                //     Livewire.dispatch("ui.business.email.received", {
                //         data: data,
                //     });

                //     console.log("🔄 Sidebar updates count incremented");

                // } else if (Alpine.store("sidebarNavStore")) {
                //     Alpine.store("sidebarNavStore").incrementUpdates();

                //     Livewire.dispatch("ui.business.email.received", {
                //         data: data,
                //     });
                //     console.log("🔄 SidebarNavStore updates count incremented");
                // } else {
                //     console.warn("⚠️ Sidebar store not found");
                // }
        }
    );

    Echo.private(`integrations.${userId}`).listen(".integration.gmail.sync.completed", (e) => {
        //Alpine.store("sync").lastEvent = e;

        /**
         * SyncCompleted broadcast from backend; caught by Echo and dispatched to
         * Livewire so components stay decoupled from Echo.
         */

        if (typeof Livewire !== 'undefined') {
            Livewire.dispatch("updates.sync.completed", {
                userId: e.userId,
                stats: e.stats,
                affectedSourceIds: e.affectedSourceIds ?? [],
            });
        }

        // --> ilerde kullanabiliriz <--
        // document.dispatchEvent(
        //     new CustomEvent("gmail-sync-completed", {
        //         detail: e,
        //     })
        // );

        // --> ilerde kullanabiliriz <--
        // Alpine.store("sync").lastEvent = e;
    });

    // document.addEventListener("initial-updates-loaded", (e) => {
    //     console.log("has updates: " + e.detail.hasUpdates);
    //     Alpine.store("overlay").setLoaded(e.detail.hasUpdates);
    // });

    // --> ilerde kullanabiliriz <--
    // document.addEventListener("gmail-sync-completed", (e) => {
    //     Alpine.store("sync").hasFreshData = true;
    //     Alpine.store("sync").lastSyncAt = Date.now();
    // });
});

// ---------------------------------------------------------------------------
// 🕵️ OBSERVABILITY & DEBUG HOOK (Product-Grade Platform)
// ---------------------------------------------------------------------------
if (import.meta.env.DEV) {
    window.__APP_DEBUG__ = {
        events: [],
        pushEvent(name, payload) {
            this.events.push({
                time: new Date().toLocaleTimeString(),
                name,
                payload
            });
            if (this.events.length > 50) this.events.shift();
        }
    };
}

document.addEventListener("livewire:initialized", () => {
    // ---------------------------------------------------------------------------
    // 🧩 UI INTERACTION ENGINE: Stack Push (Domain-Based Naming)
    // ---------------------------------------------------------------------------
    // Prevent duplicate listeners on SPA navigation
    if (!window.__stackPushInitialized) {
        Livewire.on("ui.stack.push", (data) => {
            const payload = Array.isArray(data) ? data[0] : data;

            // Resolve target Alpine instance (parent window if inside an iframe)
            let targetAlpine = window.Alpine;

        if (
            window.self !== window.top &&
            window.parent &&
            window.parent.Alpine
        ) {
            targetAlpine = window.parent.Alpine;
        }

        if (targetAlpine && targetAlpine.store("stackViewer")) {
            const store = targetAlpine.store("stackViewer");
            const sourceSlug = payload.sourceSlug || null;

            store._requestInFlight = false;

            if (store._lockFailsafe) {
                clearTimeout(store._lockFailsafe);
                store._lockFailsafe = null;
            }

            if (payload.isNavigation) {
                store.replaceTop({
                    ...payload,
                    type: payload.type || "iframe", // Preserve payload type (e.g. list vs iframe)
                    sourceSlug: sourceSlug,
                });
            } else {
                store.push({
                    ...payload,
                    type: payload.type || "iframe",
                    sourceSlug: sourceSlug,
                });
            }
        } else {
            console.warn("StackViewer store not found!");
        }
        });
        window.__stackPushInitialized = true;
    }

    // ---------------------------------------------------------------------------
    // 🧩 UI INTERACTION ENGINE: Sync Metadata (For Deep-Link Hydration)
    // ---------------------------------------------------------------------------
    if (!window.__syncMetaInitialized) {
        window.__syncMetaInitialized = true;
        Livewire.on("ui.stack.sync-metadata", (data) => {
            const payload = Array.isArray(data) ? data[0] : data;

            let targetAlpine = window.Alpine;
            if (window.self !== window.top && window.parent && window.parent.Alpine) {
                targetAlpine = window.parent.Alpine;
            }

            if (targetAlpine && targetAlpine.store("stackViewer")) {
                const store = targetAlpine.store("stackViewer");
                const index = store.stack.findIndex(l => l.publicId === payload.publicId);
                if (index !== -1) {
                    // Create a fresh copy of the layer to ensure reactivity
                    const layer = { ...store.stack[index] };
                    if (payload.hasNext !== undefined) layer.hasNext = payload.hasNext;
                    if (payload.hasPrev !== undefined) layer.hasPrev = payload.hasPrev;
                    if (payload.formatted_date) layer.formatted_date = payload.formatted_date;
                    if (payload.originalUrl !== undefined) layer.originalUrl = payload.originalUrl;
                    if (payload.isSaved !== undefined) layer.isSaved = payload.isSaved;
                    if (payload.sourceId !== undefined) layer.sourceId = payload.sourceId;
                    if (payload.sourceSlug !== undefined) layer.sourceSlug = payload.sourceSlug;
                    if (payload.isSourceFavorited !== undefined) layer.isSourceFavorited = payload.isSourceFavorited;
                    if (payload.isSourceWatched !== undefined) layer.isSourceWatched = payload.isSourceWatched;
                    if (payload.isSourceDisabled !== undefined) layer.isSourceDisabled = payload.isSourceDisabled;
                    if (payload.source) layer.source = payload.source;
                    
                    store.stack[index] = layer;
                    store.stack = [...store.stack];
                }
            }
        });

        // Close optimistic layer if server validation fails (unauthorized or deleted)
        Livewire.on("ui.stack.selection-failed", (data) => {
            const payload = Array.isArray(data) ? data[0] : data;

            let targetAlpine = window.Alpine;
            if (window.self !== window.top && window.parent && window.parent.Alpine) {
                targetAlpine = window.parent.Alpine;
            }

            const store = targetAlpine?.store("stackViewer");
            if (!store || !store.activeLayer) return;

            if (!payload?.id || String(store.activeLayer.id) === String(payload.id)) {
                store.pop();
            }
        });

        Livewire.on("save-toggle-failed", (data) => {
            const payload = Array.isArray(data) ? data[0] : data;
            const updateId = payload?.updateId;
            if (!updateId) return;

            const store = window.Alpine?.store("stackViewer");
            if (!store || !Array.isArray(store.stack)) return;

            let changed = false;
            store.stack.forEach((layer) => {
                if (layer && String(layer.id) === String(updateId)) {
                    layer.isSaved = !layer.isSaved;
                    changed = true;
                }
            });

            // Layer object is already reactive; reassigning the array would re-render all layers.
            if (changed) {
                store.updateHistoryState(true);
            }
        });

        Livewire.on("business.list.status.changed", (data) => {
            const payload = Array.isArray(data) ? data[0] : data;
            const { action, ids, data: actionData } = payload;

            let targetAlpine = window.Alpine;
            if (window.self !== window.top && window.parent && window.parent.Alpine) {
                targetAlpine = window.parent.Alpine;
            }

            if (targetAlpine && targetAlpine.store("stackViewer")) {
                const store = targetAlpine.store("stackViewer");

                if (action === "items_read" && actionData && actionData.source_id) {
                    store.stack.forEach((layer) => {
                        if (layer.sourceId && String(layer.sourceId) === String(actionData.source_id)) {
                            if (layer.source && layer.source.metrics) {
                                layer.source.metrics.unread_count = 0;
                            }
                            if (layer.unreadCount !== undefined) {
                                layer.unreadCount = 0;
                            }
                        }
                    });
                }
            }
        });
    }

    // ---------------------------------------------------------
    // 🧩 EVENT BRIDGE: Cross-Window Event Propagation
    // ---------------------------------------------------------
    const broadcastEvents = [
        "business.update.status.changed",
        "business.list.status.changed",
        "business.source.marked_read",
        "viewer-next",
        "viewer-prev",
    ];

    // 1. FORWARDER: Broadcast Livewire events across windows
    if (!window.__bridgeEventsInitialized) {
        window.__bridgeEventsInitialized = true;
        broadcastEvents.forEach((eventName) => {
            Livewire.on(eventName, (args) => {
                // Loop guard: skip events already coming from the bridge
                if (args && args.__isBridgeEvent) return;

                // PARENT -> CHILD
                if (window.self === window.top) {
                    document.querySelectorAll("iframe").forEach((iframe) => {
                        if (iframe.contentWindow) {
                            iframe.contentWindow.postMessage({
                                type: "bridge-event",
                                event: eventName,
                                args: { ...args, __isBridgeEvent: true }
                            }, window.location.origin);
                        }
                    });
                } 
                // CHILD -> PARENT
                else if (window.parent && window.parent !== window.self) {
                    window.parent.postMessage({
                        type: "bridge-event",
                        event: eventName,
                        args: { ...args, __isBridgeEvent: true }
                    }, window.location.origin);
                }
            });
        });
    }

    // 2. RECEIVER: Dispatch bridged messages to local Livewire
    if (!window.__messageBridgeInitialized) {
        window.__messageBridgeInitialized = true;
        const RENDER_ORIGIN = document.querySelector('meta[name="render-origin"]')?.content;
        const ALLOWED_ORIGINS = [window.location.origin, RENDER_ORIGIN].filter(Boolean);
        window.addEventListener("message", (event) => {
            if (!ALLOWED_ORIGINS.includes(event.origin)) return;
            if (event.data && event.data.type === "bridge-event") {
                const { event: eventName, args } = event.data;
                if (window.__APP_DEBUG__) console.log(`🌁 [Bridge] Received: ${eventName}`, args);
                Livewire.dispatch(eventName, args);
            }
        });
    }

    // 3. CHILD FORWARDER: Forward iframe actions to parent window
    if (window.self !== window.top) {
        const forwardEvents = [
            // "business.update.status.changed", // overlap with broadcastEvents
            // "business.list.status.changed",   // overlap with broadcastEvents
            // "business.source.marked_read",    // overlap with broadcastEvents
            "toggle-favorite",
            "toggle-mute",
        ];

        if (!window.__forwardEventsInitialized) {
            window.__forwardEventsInitialized = true;
            forwardEvents.forEach((eventName) => {
                Livewire.on(eventName, (...args) => {
                    const firstParam = args[0] || {};

                    // Loop guard
                    if (typeof firstParam === "object" && (firstParam.__isForwarded || firstParam.__isBroadcast))
                        return;

                    if (typeof firstParam === "object" && firstParam !== null) {
                        firstParam.__isForwarded = true;
                    }

                    window.parent.postMessage(
                        {
                            type: "forward-event",
                            event: eventName,
                            args: args,
                        },
                        window.location.origin
                    );
                });
            });
        }
    }
});

const VALID_SETTINGS_SECTIONS = ['profile', 'integrations', 'retention', 'appearance', 'content', 'aside', 'media-screen', 'shortcuts', 'ai', 'system'];

document.addEventListener("alpine:init", () => {
    const userId = document.querySelector('meta[name="user-id"]')?.content;

    new SidebarNavStore();

    //page header
    pageHeader(Alpine);

    Alpine.data("saveToggle", saveToggle);
    Alpine.data("aiConnectionForm", aiConnectionForm);
    Alpine.data("ceUpdateWatcher", ceUpdateWatcher);

    // Global UI State
    Alpine.store("ui", {
        _sidebarCollapsed: false,
        isMobile: window.innerWidth < 1024,
        
        init() {
            const prefsMeta = document.querySelector('meta[name="user-preferences"]');
            if (prefsMeta && prefsMeta.content) {
                try {
                    const prefs = JSON.parse(prefsMeta.content);
                    if (prefs.sidebar_collapsed !== undefined) {
                        this._sidebarCollapsed = prefs.sidebar_collapsed;
                    }
                } catch (e) {}
            }

            window.addEventListener('resize', () => {
                this.isMobile = window.innerWidth < 1024;
            });
        },

        get sidebarCollapsed() {
            // On mobile, the stashable sidebar should always act as expanded.
            return this.isMobile ? false : this._sidebarCollapsed;
        },

        set sidebarCollapsed(val) {
            this._sidebarCollapsed = val;
            
            // Persist preference to backend
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;
            if (csrfToken) {
                fetch('/user/preferences', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken
                    },
                    body: JSON.stringify({ sidebar_collapsed: val })
                }).catch(e => console.error("Could not persist sidebar preference", e));
            }
        }
    });

    //sidebar counts
    Alpine.store("favoritesSidebar", favoritesSidebar());

    //gmail sync jobs
    Alpine.store("sync", {
        hasFreshData: false,
        lastSyncAt: null,
    });

    Alpine.store("sourcesSidebar", {
        showInactive: false,
    });

    Alpine.store("stackViewer", {
        stack: [], 
        isNavigating: false,
        isEntering: false,
        isLeaving: false,
        isSwapping: false,
        isCooldown: false,
        navTimer: null,
        baseUrl: null,
        direction: null,
        _requestInFlight: false,
        _lastNavClick: 0,
        _lockFailsafe: null,
        _navTimers: [],
        _popstateInProgress: false,
        _popstateTimeout: null,
        
        setNavigating(val) {
            this.isNavigating = val;
            
            // Sync leaving/entering states based on top-level navigation
            if (val) {
                this.isLeaving = true;
                this.isEntering = false;
            } else {
                this.isLeaving = false;
                this.isEntering = false;
            }

            if (this.navTimer) {
                clearTimeout(this.navTimer);
                this.navTimer = null;
            }

            if (val) {
                this.navTimer = setTimeout(() => {
                    if (this.isNavigating) {
                        this.setNavigating(false);
                    }
                }, 8000);
            }
        },
        // Mobile reader: top bars hide while scrolling down, return on scroll up
        chromeHidden: false,
        currentPath: window.location.pathname.replace(/\/$/, ""),
        currentSearch: window.location.search,

        init() {
            // 1. Browser Back/Forward Dinleme (Bulletproof)
            window.addEventListener("popstate", (e) => {
                // A. Cancel any in-flight navigation to prevent stale responses from corrupting the stack
                this._requestInFlight = false;
                if (this._lockFailsafe) {
                    clearTimeout(this._lockFailsafe);
                    this._lockFailsafe = null;
                }
                while (this._navTimers && this._navTimers.length) clearTimeout(this._navTimers.pop());

                // B. Reset all animation states to prevent frozen UI
                this.isNavigating = false;
                this.isLeaving = false;
                this.isEntering = false;
                this.isSwapping = false;
                this.isCooldown = false;
                if (this.navTimer) {
                    clearTimeout(this.navTimer);
                    this.navTimer = null;
                }

                // C. Flag: Prevent livewire:navigated from wiping the stack we're about to restore
                this._popstateInProgress = true;
                // Safety fallback: clear after 2s if livewire:navigated never fires
                if (this._popstateTimeout) clearTimeout(this._popstateTimeout);
                this._popstateTimeout = setTimeout(() => { this._popstateInProgress = false; }, 2000);

                // D. Restore stack from history state (drop mobileOnly layers on desktop)
                if (e.state && e.state.stack) {
                    let restored = e.state.stack.map(item => {
                        const key = item.uniqueKey || Math.random().toString(36).substring(7);
                        return {
                            ...item,
                            uniqueKey: key,
                            layerKey: item.layerKey || key,
                            loading: false
                        };
                    });

                    if (window.innerWidth >= 1024 && restored.some(l => l.mobileOnly)) {
                        restored = restored.filter(l => !l.mobileOnly);
                        if (restored.length === 1) restored = [];
                        window.history.replaceState(
                            { stack: JSON.parse(JSON.stringify(restored)) },
                            "",
                            window.location.pathname + window.location.search
                        );
                    }

                    this.stack = restored;
                } else {
                    this.stack = [];
                }

                // E. Sync body overflow (critical: prevents scroll lock after back button)
                const shouldLock = this.stack.length > 1;
                document.body.style.overflow = shouldLock ? "hidden" : "";
                document.documentElement.style.overflow = shouldLock ? "hidden" : "";
                
                // F. Update reactive URL tracker
                this.currentPath = window.location.pathname.replace(/\/$/,  "");
                this.currentSearch = window.location.search;
            });

            window.addEventListener("ui.stack.unlock", () => {
                this._requestInFlight = false; // 👈 RESET SERVER LOCK
                this.setNavigating(false);
            });

            // Close overlay layers (such as edit panels) on close-panel
            window.addEventListener("close-panel", () => {
                if (this.isOverlay(this.activeLayer)) {
                    this.pop();
                }
            });

            // Drop mobileOnly layers when resizing to desktop
            window.addEventListener("resize", () => {
                if (window.innerWidth >= 1024 && this.stack.some(l => l.mobileOnly)) {
                    this.stack = this.stack.filter(l => !l.mobileOnly);
                    if (this.stack.length === 1) this.stack = [];
                    this.updateHistoryState(true);
                }
            });

            Alpine.effect(() => {
                if (this.isOpen) {
                    document.body.style.overflow = "hidden";
                    document.documentElement.style.overflow = "hidden";
                } else {
                    document.body.style.overflow = "";
                    document.documentElement.style.overflow = "";
                }
            });

            let hydratedOnReload = false;

            if (
                window.viewerDeepLinkStack &&
                Array.isArray(window.viewerDeepLinkStack)
            ) {
                // Ensure consistent client-side keys on hydration
                this.stack = window.viewerDeepLinkStack.map(item => {
                    const key = item.uniqueKey || Math.random().toString(36).substring(7);
                    return {
                        ...item,
                        uniqueKey: key,
                        layerKey: item.layerKey || key,
                        scrolled: false
                    };
                });

                const hadMobileOnly = window.innerWidth >= 1024 && this.stack.some(l => l.mobileOnly);
                const rootFallback = this.stack[0];
                if (hadMobileOnly) {
                    this.stack = this.stack.filter(l => !l.mobileOnly);
                    if (this.stack.length === 1) this.stack = [];
                }

                hydratedOnReload = true;

                // Seed SourceStateStore from deep-link state; sidebar lazy-loads after
                // topbar so toggle buttons need this.
                this.stack.forEach(layer => {
                    if (layer.sourceId) {
                        Alpine.store('sourceState').init(layer.sourceId, {
                            isSourceFavorited: layer.isSourceFavorited ?? layer.source?.is_favorite ?? false,
                            isSourceWatched: layer.isSourceWatched ?? layer.source?.is_watched ?? false,
                            isSourceDisabled: layer.isSourceDisabled ?? layer.source?.is_disabled ?? false,
                            sourceName: layer.source?.name ?? layer.title ?? '',
                            sourceDomain: layer.source?.domain ?? '',
                            unreadCount: layer.source?.metrics?.unread_count || layer.source?.unread_count || 0,
                            totalCount: layer.source?.metrics?.total_count || layer.source?.total_count || 0,
                        });
                    }
                });

                const rootItem = this.stack[0] || rootFallback;
                this.baseUrl = this.deriveBaseUrl(rootItem);

                if (hadMobileOnly) {
                    this.updateHistoryState(true);
                } else {
                    const currentUrl = window.location.pathname + window.location.search;

                    window.history.replaceState(
                        { stack: JSON.parse(JSON.stringify(this.stack)) },
                        "",
                        currentUrl
                    );
                }

                window.viewerDeepLinkStack = null;
            }

            document.addEventListener("livewire:navigated", () => {
                const store = Alpine.store("stackViewer");
                if (store) {
                    store.currentPath = window.location.pathname.replace(/\/$/, "");
                    store.currentSearch = window.location.search;

                    // GUARD: If this navigation was triggered by browser back/forward,
                    // the stack was already restored by popstate — do NOT wipe it.
                    if (store._popstateInProgress) {
                        store._popstateInProgress = false;
                        if (store._popstateTimeout) {
                            clearTimeout(store._popstateTimeout);
                            store._popstateTimeout = null;
                        }
                        return;
                    }

                    // SPA Hydration: Check for deep-link stack on the new page
                    if (window.viewerDeepLinkStack && Array.isArray(window.viewerDeepLinkStack)) {
                        store.hydrateStack(window.viewerDeepLinkStack);
                        window.viewerDeepLinkStack = null;
                        hydratedOnReload = false; // Reset if we navigated to a new deep link
                    } else if (hydratedOnReload) {
                        // Skip the first wipe after a reload-hydration
                        hydratedOnReload = false; // Next navigation WILL clear it
                    } else {
                        // NEW: If we navigated to a new page normally (no deep link), 
                        // we must clear the old stack to avoid ghost modals and wrong active states.
                        store.baseUrl = window.location.pathname;
                        store.closeAll(false); // 👈 Critical: Do NOT update history, Livewire already did it
                    }
                }
            });

            // An open menu closes itself on Escape before the listener below runs,
            // so whether one was open is noted on the way down.
            window.addEventListener("keydown", (e) => {
                if (e.key === "Escape") {
                    this._menuWasOpen = document.querySelector("[data-flux-menu]:popover-open, [data-flux-navmenu]:popover-open, [data-row-actions-open]") !== null;
                }
            }, true);

            // 1. MAIN WINDOW ESC LISTENER
            window.addEventListener("keydown", (e) => {
                if (e.key === "Escape") {
                    if (e.shiftKey || e.metaKey || e.ctrlKey) {
                        this.closeAll();
                    } else {
                        this.handleEscape(e);
                    }

                    // Blur non-input elements on Escape so mouse-click focus does not
                    // show a focus ring; an open <dialog> manages its own focus.
                    const focused = document.activeElement;
                    if (
                        focused && focused !== document.body &&
                        !document.querySelector('dialog[open]') &&
                        !focused.matches('input, textarea, select, [contenteditable], [contenteditable] *')
                    ) {
                        focused.blur();
                    }
                }
            });

        },

        updateUrlParameter(url, param, value) {
            try {
                const urlObj = new URL(url, window.location.origin);
                if (value) {
                    urlObj.searchParams.set(param, value);
                } else {
                    urlObj.searchParams.delete(param);
                }
                return urlObj.pathname + urlObj.search;
            } catch (e) {
                return url;
            }
        },

        push(item) {
            this.setNavigating(false);

            // Auto-close stashed mobile sidebar when opening a new layer
            if (document.body.hasAttribute('data-show-stashed-sidebar')) {
                document.body.removeAttribute('data-show-stashed-sidebar');
            }

            // Duplicate guard
            const top = this.activeLayer;
            if (top && top.url === item.url) return;

            // Circular navigation guard: jump back to existing layer if already in stack
            const existingIndex = this.stack.findIndex(l => l.url === item.url);
            if (existingIndex !== -1 && existingIndex < this.stack.length - 1) {
                this.jumpTo(existingIndex);
                return;
            }

            // Automatically push a background layer when opening a detail/list layer on an empty stack
            if (this.stack.length === 0) {
                this.baseUrl = window.location.pathname;

                const modalContexts = ['unread', 'saved', 'recently-read', 'trash', 'search', 'settings', 'sources', 'discoveries', 'integration-google', 'favorites', 'watchlist', 'topics'];
                const needsBackground = item.type === 'iframe' || item.type === 'detail' || this.isOverlay(item) || modalContexts.includes(item.context);

                if (needsBackground) {
                    const bgKey = 'bg-' + Math.random().toString(36).substring(7);
                    this.stack.push({
                        type: 'list',
                        context: this.currentContext, 
                        url: this.currentPath || window.location.pathname,
                        uniqueKey: bgKey,
                        layerKey: bgKey
                    });
                }
            }

            const newKey = Math.random().toString(36).substring(7);
            this.stack.push({
                ...item,
                section: item.section || null,
                uniqueKey: item.uniqueKey || newKey,
                layerKey: item.layerKey || item.uniqueKey || newKey,
                loading: item.type === 'iframe' || item.type === 'list' || this.isOverlay(item), 
                scrolled: false,
            });

            this.stack = [...this.stack];
            this.updateHistoryState();
        },

        pop(updateHistory = true) {
            if (this.stack.length === 0) return;

            this.stack.pop();

            // Clear the lone invisible background layer so it does not trap sidebar focus
            if (this.stack.length === 1) {
                this.stack = [];
            }

            this.stack = [...this.stack];

            if (this.stack.length === 0) {
                document.body.style.overflow = "";
                document.documentElement.style.overflow = "";
            }

            if (updateHistory) {
                this.updateHistoryState();
            }
        },

        hydrateStack(newStack) {
            this.stack = newStack.map(item => {
                const key = item.uniqueKey || (crypto.randomUUID ? crypto.randomUUID() : (Date.now() + Math.random().toString(36).substr(2, 9)));
                return {
                    ...item,
                    uniqueKey: key,
                    layerKey: item.layerKey || key,
                    scrolled: false
                };
            });

            if (window.innerWidth >= 1024 && this.stack.some(l => l.mobileOnly)) {
                this.stack = this.stack.filter(l => !l.mobileOnly);
                if (this.stack.length === 1) this.stack = [];
            }

            // Seed SourceStateStore from hydrated stack layers
            this.stack.forEach(layer => {
                if (layer.sourceId) {
                    Alpine.store('sourceState').init(layer.sourceId, {
                        isSourceFavorited: layer.isSourceFavorited ?? layer.source?.is_favorite ?? false,
                        isSourceWatched: layer.isSourceWatched ?? layer.source?.is_watched ?? false,
                        isSourceDisabled: layer.isSourceDisabled ?? layer.source?.is_disabled ?? false,
                        sourceName: layer.source?.name ?? layer.title ?? '',
                        sourceDomain: layer.source?.domain ?? '',
                        unreadCount: layer.source?.metrics?.unread_count ?? 0,
                        totalCount: layer.source?.metrics?.total_count ?? 0,
                    });
                }
            });

            this.updateHistoryState(true); // Force replace current URL to match stack
        },

        closeAll(updateHistory = true) {
            this.stack = [];
            document.body.style.overflow = "";
            document.documentElement.style.overflow = "";

            if (updateHistory) {
                this.updateHistoryState();
            }
        },

        jumpTo(index) {
            this.isNavigating = false;
            this.isLeaving = false;
            this.isEntering = false;
            this.isSwapping = false;
            this.isCooldown = false;
            if (this.navTimer) { clearTimeout(this.navTimer); this.navTimer = null; }
            if (index >= 0 && index < this.stack.length) {
                this.stack = this.stack.slice(0, index + 1);
                this.updateHistoryState();
            }
        },

        updateHistoryState(forceReplace = false) {
            const currentItem = this.stack[this.stack.length - 1];

            let newPath = "";

            if (!currentItem) {
                newPath = this.baseUrl || "/updates";
            } else if (currentItem.historyPath) {
                // Use explicit historyPath when provided by the layer
                newPath = currentItem.historyPath;
            } else {
                switch (currentItem.context) {
                    case "search": {
                        newPath = (currentItem.type === "iframe" && currentItem.publicId) 
                            ? `/search/view/${currentItem.publicId}` 
                            : `/search`;
                        break;
                    }

                    case "settings": {
                        let page = null;
                        if (currentItem.url) {
                            try {
                                page = new URL(currentItem.url, window.location.origin).searchParams.get("page");
                            } catch (e) {}
                        }
                        newPath = VALID_SETTINGS_SECTIONS.includes(page) ? `/settings/${page}` : "/settings";
                        break;
                    }

                    case "integration-google":
                        newPath = "/integrations";
                        break;

                    case "discoveries":
                        newPath = "/discoveries";
                        break;

                    case "sources":
                        newPath = (currentItem.type === "list")
                            ? (currentItem.sourceSlug ? `/sources/${currentItem.sourceSlug}/latest` : "/sources")
                            : `/sources/${currentItem.sourceSlug}/view/${currentItem.publicId}`;
                        break;

                    // Without a topic key this is the list of all topics.
                    // topicView 'sources' lists sources under the topic rather than /sources/{x}.
                    case "topics":
                        newPath = currentItem.topic
                            ? `/topics/${currentItem.topic}${currentItem.topicView === 'sources' ? '/sources' : ''}`
                            : "/topics";
                        break;

                    default:
                        let ctx = currentItem.context || "updates";

                        if (currentItem.type === "list") {
                            newPath = `/${ctx}`;
                        } else {
                            newPath = `/${ctx}/view/${currentItem.publicId}`;
                        }
                        break;
                }
            }

            if (currentItem) {
                const queryParams = new URLSearchParams();

                // 1. Search parameters (Only in search context)
                if (currentItem.context === 'search') {
                    const q = currentItem.query || currentItem.q || "";
                    if (q.trim()) queryParams.set('q', q.trim());
                    if (currentItem.sourceSlug) queryParams.set('source', currentItem.sourceSlug);
                }

                // 2. Preserve generic filter query params
                if (currentItem.url) {
                    try {
                        const originalUrl = new URL(currentItem.url, window.location.origin);
                        const filterParams = ['unread_only', 'status', 'mode'];
                        filterParams.forEach(p => {
                            if (originalUrl.searchParams.has(p)) {
                                queryParams.set(p, originalUrl.searchParams.get(p));
                            }
                        });
                    } catch (e) {}
                }

                const queryString = queryParams.toString();
                if (queryString) {
                    newPath += (newPath.includes('?') ? '&' : '?') + queryString;
                }
            }

            const currentFullUrl = decodeURI(
                window.location.pathname + window.location.search
            );

            if (forceReplace || currentFullUrl === newPath) {
                window.history.replaceState(
                    { stack: JSON.parse(JSON.stringify(this.stack)) },
                    "",
                    newPath
                );
            } else {
                window.history.pushState(
                    { stack: JSON.parse(JSON.stringify(this.stack)) },
                    "",
                    newPath
                );
            }

            // Sync internal trackers for reactive UI (Sidebar active states)
            try {
                const urlObj = new URL(newPath, window.location.origin);
                this.currentPath = urlObj.pathname.replace(/\/$/, "");
                this.currentSearch = urlObj.search;
            } catch (e) {
                this.currentPath = window.location.pathname.replace(/\/$/, "");
            }

            // Sync background dashboard feed when stack is empty (returning to base)
            if (this.stack.length === 0) {
                setTimeout(() => {
                    if (window.Livewire) {
                        const targetMode = this.currentContext || 'updates';
                        window.Livewire.dispatch('dashboard-mode-refresh', { newMode: targetMode });
                    }
                }, 50);
            }
        },

        _performSoftReplace(item) {

            if (this.stack.length === 0) return;

            const index = this.stack.length - 1;
            const top = this.stack[index];
            

            // Signal the leaving layer which way to go
            top.exitDirection = item.direction;

            // 🚀 FORCE REFRESH: Generate a new unique key for the CONTENT only
            // layerKey will stay the same to keep the Modal DOM stable in x-for
            top.uniqueKey = Math.random().toString(36).substring(7);

            // Reactivity Fix: Mutate properties directly instead of replacing the object.
            Object.keys(item).forEach(key => {
                if (key !== 'uniqueKey' && key !== 'layerKey') { 
                    top[key] = item[key];
                }
            });
            
            top.direction = item.direction || null;
            top.loading = true;
            top.scrolled = false;

            // Re-assign to trigger Alpine reactivity
            this.stack = [...this.stack];

            this.updateHistoryState();
        },

        _navTimers: [],

        replaceTop(item) {
            // Clear any pending navigation timeouts to prevent animation collisions from rapid clicks
            while(this._navTimers.length) clearTimeout(this._navTimers.pop());

            if (this.isNavigating) {
                // Darken iframe before swapping to prevent flicker
                if (this.stack.length > 0) {
                    this.stack[this.stack.length - 1].loading = true;
                }

                this._navTimers.push(setTimeout(() => {
                    // 🚀 HARDWARE-LEVEL FIX: Synchronously force opacity to 0 before removing animation classes
                    const wrapper = document.getElementById('viewer-content-wrapper');
                    if (wrapper) wrapper.style.opacity = '0';

                    this.isLeaving = false;
                    this.isSwapping = true;
                    this._performSoftReplace(item);
                    
                    // Release the navigation lock ONLY AFTER the DOM has swapped
                    this._requestInFlight = false;
                    if (this._lockFailsafe) {
                        clearTimeout(this._lockFailsafe);
                        this._lockFailsafe = null;
                    }
                    
                    requestAnimationFrame(() => {
                        this.isSwapping = false;
                        this.isEntering = true;
                        
                        // Remove the raw opacity lock so the slide-in animation can take over
                        if (wrapper) wrapper.style.opacity = '';
                        
                        this._navTimers.push(setTimeout(() => {
                            this.isEntering = false;
                            this.isNavigating = false;
                            
                            // 🚀 1 SECOND COOLDOWN: Enforce a strict delay before allowing the next navigation
                            this.isCooldown = true;
                            this._navTimers.push(setTimeout(() => {
                                this.isCooldown = false;
                            }, 1000));
                        }, 450));
                    });
                }, 300));
            } else {
                this._performSoftReplace(item);
                this._requestInFlight = false;
                if (this._lockFailsafe) {
                    clearTimeout(this._lockFailsafe);
                    this._lockFailsafe = null;
                }
            }
        },


        get currentContext() {
            // 1. Find the highest non-overlay list layer to determine sidebar active state
            for (let i = this.stack.length - 1; i >= 0; i--) {
                if (this.stack[i].type === 'list' && !this.isOverlay(this.stack[i])) {
                    return this.stack[i].context;
                }
            }

            // 2. High-Reliability Fallback: Use Navigation Path Matching
            const path = (this.currentPath || window.location.pathname).replace(/\/$/, "");
            
            if (path.includes('/sources')) return 'sources';
            if (path.includes('/saved')) return 'saved';
            if (path.includes('/recently-read')) return 'recently-read';
            if (path.includes('/trash')) return 'trash';
            if (path.includes('/unread')) return 'unread';
            if (path.includes('/updates')) return 'updates';
            if (path.includes('/search')) return 'search';

            // 3. Last Resort
            return window.currentContext || 'updates';
        },

        get activeSourceSlug() {
            // 1. Check stack for any layer with source info
            for (let i = this.stack.length - 1; i >= 0; i--) {
                if (this.stack[i].sourceSlug) return this.stack[i].sourceSlug;
                if (this.stack[i].source && this.stack[i].source.slug) return this.stack[i].source.slug;
            }
            
            // 2. Fallback to URL pattern: /sources/{slug}
            const path = (this.currentPath || window.location.pathname).replace(/\/$/, "");
            const match = path.match(/^\/sources\/([^\/?#]+)/);
            // Ignore 'latest' or 'viewer' as slugs
            if (match && !['latest', 'viewer', 'index'].includes(match[1])) {
                return match[1];
            }
            return null;
        },

        get activeSourceId() {
            // Check stack for any layer with source id
            for (let i = this.stack.length - 1; i >= 0; i--) {
                if (this.stack[i].sourceId) return this.stack[i].sourceId;
                if (this.stack[i].source && this.stack[i].source.id) return this.stack[i].source.id;
            }
            return null;
        },

        get activeLayer() {
            if (this.stack.length === 0) return null;
            return this.stack[this.stack.length - 1];
        },

        inspect() {
            return {
                stackSize: this.stack.length,
                layers: JSON.parse(JSON.stringify(this.stack)),
                activeLayer: this.activeLayer,
                history: {
                    baseUrl: this.baseUrl,
                    currentState: window.history.state
                },
                diagnostics: {
                    hasBridge: typeof Livewire !== 'undefined',
                    viewport: `${window.innerWidth}x${window.innerHeight}`
                }
            };
        },

        toggleSave() {
            const item = this.activeLayer;
            if (!item) return;

            item.isSaved = !item.isSaved;

            Livewire.dispatch("toggle-save", { updateId: item.id });
            this.updateHistoryState(true);
        },

        toggleFavorite() {
            const item = this.activeLayer;
            if (!item?.sourceId) return;
            Alpine.store('sourceState').toggle(item.sourceId, 'isSourceFavorited');
            Livewire.dispatch("toggle-favorite", { sourceId: item.sourceId });
            this.updateHistoryState(true);
        },

        toggleWatchlist() {
            const item = this.activeLayer;
            if (!item?.sourceId) return;
            Alpine.store('sourceState').toggle(item.sourceId, 'isSourceWatched');
            Livewire.dispatch("toggle-watchlist", { sourceId: item.sourceId });
            this.updateHistoryState(true);
        },

        toggleDisable() {
            const item = this.activeLayer;
            if (!item?.sourceId) return;
            const nextState = !(Alpine.store('sourceState').get(item.sourceId)?.isSourceDisabled ?? item.isSourceDisabled);
            Alpine.store('sourceState').toggle(item.sourceId, 'isSourceDisabled');
            const toastId = Alpine.store('toastCenter')?.show({
                message: nextState ? 'Source disabled' : 'Source enabled',
                style: 'success',
            });
            if (toastId) {
                Livewire.on('disable-toggle-failed', (d) => {
                    const p = Array.isArray(d) ? d[0] : d;
                    if (String(p?.sourceId) === String(item.sourceId)) {
                        Alpine.store('toastCenter')?.dismissToast(toastId);
                    }
                });
            }
            Livewire.dispatch("toggle-disable", { sourceId: item.sourceId });
            this.updateHistoryState(true);
        },

        markAllAsRead() {
            const item = this.activeLayer;
            if (!item || !item.sourceId) return;

            const unreadCount = Number(
                item.source?.metrics?.unread_count
                ?? (Alpine.store('sourceState').get(item.sourceId)?.unreadCount ?? 0)
                ?? 0
            );

            // Optimistic update + toast (neutral text when count is unknown)
            if (item.source && item.source.metrics) {
                item.source.metrics.unread_count = 0;
            }
            Alpine.store('sourceState').markAsRead(item.sourceId);
            const toastId = Alpine.store('toastCenter')?.show({
                message: unreadCount > 0 ? `${unreadCount} updates marked as read` : 'Marked as read',
                style: 'success',
            });

            Livewire.dispatch("mark-source-as-read", { sourceId: item.sourceId, clientToastId: toastId });
            this.updateHistoryState(true);
        },

        navigate(direction) {
            if (this.stack.length === 0) return;
            // STRICT COOLDOWN: Block navigation if cooldown is active
            if (this.isCooldown) {
                return;
            }

            // DEBOUNCE: Don't allow rapid clicks less than 250ms apart
            const now = Date.now();
            if (this._lastNavClick && (now - this._lastNavClick < 250)) {
                return;
            }
            this._lastNavClick = now;

            // LOCK: Don't allow simultaneous server requests
            if (this._requestInFlight) {
                console.warn("⚠️ [StackViewer] Request in flight - blocking");
                return;
            }

            const requestId = Math.random().toString(36).substring(7);
            
            this._requestInFlight = true;

            // Failsafe: force-unlock after 5s if no response arrives
            this._lockFailsafe = setTimeout(() => {
                if (this._requestInFlight) {
                    this._requestInFlight = false;
                    this.setNavigating(false);
                }
            }, 5000);

            // EFECT RESTART: Force a state change even if already navigating
            this.setNavigating(false); 
            
            requestAnimationFrame(() => {
                this.setNavigating(true);
                this.direction = direction === 'viewer-next' ? 'next' : 'prev';

                // Livewire Dispatch
                Livewire.dispatch(direction, { 
                    context: this.currentContext,
                    section: this.stack.length > 0 
                        ? (this.stack[this.stack.length - 1].section || null) 
                        : null,
                    t: now,
                    requestId: requestId,
                    currentId: this.stack.length > 0 ? this.stack[this.stack.length - 1].id : null
                });
            });

        },

        handleEscape(e) {
            if (window.Alpine) {
                const contextMenu = window.Alpine.store("contextMenu");
                if (contextMenu && contextMenu.isOpen) {
                    contextMenu.close();
                    e.preventDefault();
                    return;
                }
            }

            // Let an open Flux modal / HTML dialog handle Escape itself
            if (document.querySelector('dialog[open]')) {
                return;
            }

            // Escape in an open menu closes only the menu
            if (this._menuWasOpen) {
                return;
            }

            if (!this.isOpen) return;

            e.preventDefault();

            this.pop();
        },

        deriveBaseUrl(item) {
            if (!item || !item.context) return "/updates"; // Fallback

            let ctx = item.context;

            // For these specific viewer contexts, the base URL should usually be the updates feed
            if (["unread", "saved", "recently-read", "trash", "search", "settings", "integration-google"].includes(ctx)) {
                return "/updates";
            }

            return `/${ctx}`;
        },

        next() {
            this.navigate("viewer-next");
        },

        prev() {
            this.navigate("viewer-prev");
        },

        get isOpen() {
            return this.stack.length > 1;
        },
        isOverlay(layer) {
            return Boolean(layer && layer.overlay);
        },
        openEditSource(sourceId, url = null) {
            if (!sourceId && !url) return;
            const resolvedUrl = url || `/sources/${sourceId}/edit`;
            const historyPath = sourceId ? `/sources/${sourceId}/edit` : new URL(resolvedUrl, window.location.origin).pathname;
            this.push({
                type: 'list',
                overlay: true,
                title: 'Edit Source',
                url: resolvedUrl,
                historyPath,
            });
        },
        isTopLayer(layerKey) {
            if (this.stack.length === 0) return false;
            return this.stack[this.stack.length - 1].uniqueKey === layerKey;
        },

        // Persistent page aside: walks down from top of stack, skipping source/detail layers.
        get activeAside() {
            // Hide aside in reader mode (iframe on top)
            if (this.activeLayer?.type === 'iframe') return null;

            const registry = (typeof window !== 'undefined' && window.__neuplaceAsides) || { asides: [], suppressedContexts: [] };
            const asides = Array.isArray(registry.asides) ? registry.asides : [];
            const suppressedContexts = Array.isArray(registry.suppressedContexts) ? registry.suppressedContexts : [];

            // Root aside only on the home page (empty stack or background layer only)
            if (this.stack.length <= 1) {
                return asides.find((a) => a.match === 'root' && a.context === this.currentContext)?.id ?? null;
            }

            for (let i = this.stack.length - 1; i >= 0; i--) {
                const layer = this.stack[i];
                if (!layer || layer.type !== 'list' || this.isOverlay(layer)) continue;

                // The topic's own sources page lists the same sources, so it carries no aside.
                if (layer.topicView === 'sources') return null;

                const matched = asides.find((a) => a.match === 'layer' && a.context === layer.context
                    && !(a.requires === 'topic' && !layer.topic));
                if (matched) return matched.id;

                if (
                    suppressedContexts.includes(layer.context)
                    && !layer.sourceSlug
                    && !layer.sourceId
                    && !layer.source
                ) {
                    return null;
                }
            }

            return null;
        },

        // Topic key of the page the topic aside belongs to; null when that aside is not active.
        get activeTopic() {
            if (this.activeAside !== 'topic') return null;
            for (let i = this.stack.length - 1; i >= 0; i--) {
                const layer = this.stack[i];
                if (layer && layer.type === 'list' && !this.isOverlay(layer) && layer.topic && !layer.topicView) {
                    return layer.topic;
                }
            }
            return null;
        },

        get activeSettingsSection() {
            for (let i = this.stack.length - 1; i >= 0; i--) {
                const layer = this.stack[i];
                if (layer && layer.type === 'list' && layer.context === 'settings') {
                    if (!layer.url) return 'aside';
                    try {
                        const raw = new URL(layer.url, window.location.origin).searchParams.get('page');
                        // Old links: Appearance lives on Home, AI on System (as in settings/viewer.blade.php).
                        const page = { appearance: 'aside', ai: 'system' }[raw] ?? raw;
                        return VALID_SETTINGS_SECTIONS.includes(page) ? page : 'aside';
                    } catch (e) {
                        return 'aside';
                    }
                }
            }
            return 'aside';
        },
    });

    // Mobile aside button visibility and toggle (independent of stackViewer)
    Alpine.store("mobileAside", {
        isDesktop: window.innerWidth >= 1024,
        asideHasItems: {},

        init() {
            window.addEventListener("resize", () => {
                this.isDesktop = window.innerWidth >= 1024;
            });
        },

        setHasItems(id, has) {
            if (!id) return;
            this.asideHasItems = { ...this.asideHasItems, [id]: Boolean(has) };
        },

        _resolveActiveDef() {
            const sv = Alpine.store("stackViewer");
            if (!sv) return null;
            if (sv.isOverlay(sv.activeLayer)) return null;

            const activeId = sv.activeAside;
            if (!activeId || activeId === "settings") return null;

            const registry = (typeof window !== "undefined" && window.__neuplaceAsides) || { asides: [] };
            const asides = Array.isArray(registry.asides) ? registry.asides : [];
            const def = asides.find((a) => a.id === activeId);
            if (!def || def.requires) return null;

            if (sv.stack.length <= 1) {
                if (def.match !== "root" || def.context !== sv.currentContext) return null;
            } else {
                const top = sv.activeLayer;
                if (!top || top.type !== "list" || def.match !== "layer" || def.context !== top.context) return null;
            }

            const hasItems = !def.hide_when_empty || Boolean(this.asideHasItems[activeId]);
            return hasItems ? def : null;
        },

        get visible() {
            if (this.isDesktop) return false;
            return Boolean(this._resolveActiveDef());
        },

        open() {
            const def = this._resolveActiveDef();
            if (!def) return;

            Alpine.store("stackViewer").push({
                type: "list",
                context: "aside",
                overlay: true,
                mobileOnly: true,
                title: def.heading || "Browse",
                url: `/viewer/aside/${def.id}`,
                historyPath: `/${def.context}/list`,
            });
        },
    });
});



document.addEventListener("alpine:init", () => {
    // Keyboard Shortcuts Store (single source from config/shortcuts.php via window.__neuplaceShortcuts)
    Alpine.store("shortcuts", {
        items: Array.isArray(window.__neuplaceShortcuts) ? window.__neuplaceShortcuts : [],
        get isMac() {
            const platform = navigator.userAgentData?.platform || navigator.platform || "";
            return /mac/i.test(platform);
        },
        find(id) {
            return this.items.find((item) => item.id === id) || null;
        },
        formatKey(shortcut, spaced = true) {
            if (!shortcut) return "";
            const keyLabel = shortcut.key === "Escape"
                ? "Esc"
                : (shortcut.key.length === 1 ? shortcut.key.toUpperCase() : shortcut.key);
            if (shortcut.modifier === "mod") {
                if (this.isMac) {
                    return spaced ? `⌘ ${keyLabel}` : `⌘${keyLabel}`;
                }
                const other = shortcut.otherModifier === "shift" ? "Shift" : "Ctrl";
                return spaced ? `${other} ${keyLabel}` : `${other}+${keyLabel}`;
            }
            return keyLabel;
        },
        keyFor(id, spaced = true) {
            return this.formatKey(this.find(id), spaced);
        },
        titleFor(id, fallback = "") {
            const item = this.find(id);
            if (!item) return fallback;
            const base = fallback || item.label;
            const key = this.formatKey(item, false);
            return key ? `${base} ${key}` : base;
        },
        matches(shortcut, event) {
            if (!shortcut || !event || event.repeat || typeof event.key !== "string") return false;
            if (event.shiftKey || event.altKey) return false;
            if (shortcut.modifier === "mod") {
                // Cmd or Ctrl, not both: before config/shortcuts.php both opened Search on every platform.
                const modPressed = event.metaKey !== event.ctrlKey;
                if (!modPressed) return false;
            } else if (event.metaKey || event.ctrlKey) {
                return false;
            }
            return event.key.toLowerCase() === String(shortcut.key).toLowerCase();
        },
    });

    // Context Menu Store
    Alpine.store("contextMenu", {
        isOpen: false,
        sourceId: null,
        sourceName: "",
        isDisabled: false,
        isPinned: false,
        isFavorite: false,
        position: { x: 0, y: 0 },
        editingSource: null,
        editingContext: null,
        editName: "",
        context: "",

        open(
            sourceId,
            sourceName,
            isDisabled,
            isPinned,
            isFavorite,
            context,
            event
        ) {
            this.sourceId = sourceId;
            this.sourceName = sourceName;
            this.isDisabled = isDisabled;
            this.isPinned = isPinned;
            this.isFavorite = isFavorite;
            this.context = context;
            this.isOpen = true;
            // this.position = {
            //     x: event.clientX,
            //     y: event.clientY,
            // };

            setTimeout(() => {
                const handler = (e) => {
                    if (!e.target.closest(".context-menu")) {
                        this.close();
                        document.removeEventListener("click", handler);
                    }
                };
                document.addEventListener("click", handler);
            }, 100);
        },

        close() {
            this.isOpen = false;
            this.sourceId = null;
            this.sourceName = "";
            this.isDisabled = false;
            this.isPinned = false;
            this.isFavorite = false;
            this.context = null;
            this.position = { x: 0, y: 0 };
        },

        toggleFavorite() {
            const sourceId = this.sourceId;
            Alpine.store("sourceState").toggle(sourceId, "isSourceFavorited");
            Livewire.dispatch("toggle-favorite", { sourceId });
            this.close();
        },

        toggleDisable() {
            const sourceId = this.sourceId;
            const nextState = !(Alpine.store("sourceState").get(sourceId)?.isSourceDisabled ?? this.isDisabled);
            Alpine.store("sourceState").toggle(sourceId, "isSourceDisabled");
            Alpine.store("toastCenter")?.show({
                message: nextState ? "Source disabled" : "Source enabled",
                style: "success",
            });
            Livewire.dispatch("toggle-disable", { sourceId });
            this.close();
        },

        togglePin() {
            Livewire.dispatch("toggle-pin", { sourceId: this.sourceId });
            this.close();
        },

        startEditing(sourceId, sourceName, context) {
            this.close();
            this.editingSource = sourceId;
            this.editName = sourceName;
            this.editingContext = context;
        },

        cancelEditing() {
            this.editingSource = null;
            this.editingContext = null;
            this.editName = "";
        },

        saveEdit() { 
            const newName = this.editName ? this.editName.trim() : '';
            
            if (this.editingSource) {
                // Frontend Validation Layer
                if (!newName || newName.length < 2 || newName.length > 100) {
                    Livewire.dispatch('ui.notify', { 
                        type: 'system.failed', 
                        message: 'Name must be between 2 and 100 characters.' 
                    });
                    this.cancelEditing();
                    return;
                }

                const nameRegex = /^[\p{L}\p{N}\s\-_]+$/u;
                
                if (!nameRegex.test(newName)) {
                    Livewire.dispatch('ui.notify', { 
                        type: 'system.failed', 
                        message: 'Name can only contain letters, numbers, spaces, and - _ characters.' 
                    });
                    this.cancelEditing();
                    return;
                }

                Alpine.store('sourceState').updateMeta(this.editingSource, {
                    sourceName: newName
                });

                Livewire.dispatch("rename-source", {
                    sourceId: this.editingSource,
                    newName: newName,
                    context: this.editingContext || this.context,
                });

                this.cancelEditing();
            }
        },
        setContext(context) {
            this.context = context;
        },
    });
});

document.addEventListener("ui.modal.close", (e) => {
    Flux.modal(e.name).close();
});

// --- Mobile UX Scripts (Swipe Left & Scroll Reset) ---
document.addEventListener('DOMContentLoaded', () => {
    let touchStartX = 0;
    let touchEndX = 0;
    
    // --- 1. Swipe Left to Close ---
    document.addEventListener('touchstart', e => {
        // Only track if sidebar is open
        if (!document.body.hasAttribute('data-show-stashed-sidebar')) return;
        touchStartX = e.changedTouches[0].screenX;
    }, { passive: true });

    document.addEventListener('touchend', e => {
        if (!document.body.hasAttribute('data-show-stashed-sidebar')) return;
        touchEndX = e.changedTouches[0].screenX;
        
        // Swipe Left (Start > End by at least 50px)
        if (touchStartX - touchEndX > 50) {
            document.body.removeAttribute('data-show-stashed-sidebar');
        }
    }, { passive: true });

    // --- 2. Reset Scroll Position on Close ---
    const sidebar = document.querySelector('[data-flux-sidebar]');
    if (sidebar) {
        const scrollContainer = sidebar.querySelector('.overflow-y-auto');
        if (scrollContainer) {
            const observer = new MutationObserver((mutations) => {
                mutations.forEach((mutation) => {
                    if (mutation.attributeName === 'data-show-stashed-sidebar') {
                        // If it was just removed (menu closed)
                        if (!document.body.hasAttribute('data-show-stashed-sidebar')) {
                            // Wait for the 300ms slide-out animation to finish before resetting
                            setTimeout(() => {
                                scrollContainer.scrollTop = 0;
                            }, 350);
                        }
                    }
                });
            });
            observer.observe(document.body, { attributes: true });
        }
    }
});

