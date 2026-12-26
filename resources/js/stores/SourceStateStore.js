// resources/js/stores/SourceStateStore.js
export default function SourceStateStore() {
    return {
        // Source state keyed by sourceId: { [sourceId]: { isSourceFavorited, isSourceWatched, isSourceDisabled, isSourcePenalized } }
        sources: {},
        totalUnread: 0,

        setTotalUnread(n) {
            this.totalUnread = Math.max(0, Number(n) || 0);
        },

        /**
         * Register initial state for a source without overwriting existing entries.
         */
        init(sourceId, data = {}) {
            const key = String(sourceId);
            if (!this.sources[key]) {
                this.sources[key] = Alpine.reactive({
                    isSourceFavorited: data.isSourceFavorited ?? false,
                    isSourceWatched: data.isSourceWatched ?? false,
                    isSourceDisabled: data.isSourceDisabled ?? false,
                    isSourcePenalized: data.isSourcePenalized ?? false,
                    sourceName: data.sourceName ?? '',
                    sourceDomain: data.sourceDomain ?? '',
                    unreadCount: data.unreadCount ?? 0,
                    totalCount: data.totalCount ?? 0
                });
            } else {
                // Only merge truthy values so partial components do not clobber true flags.
                const state = this.sources[key];
                if (data.isSourceFavorited) state.isSourceFavorited = true;
                if (data.isSourceWatched) state.isSourceWatched = true;
                if (data.isSourceDisabled) state.isSourceDisabled = true;
                if (data.isSourcePenalized) state.isSourcePenalized = true;
                if (data.sourceName) state.sourceName = data.sourceName;
                if (data.sourceDomain) state.sourceDomain = data.sourceDomain;
                // Do not overwrite authoritative counts from initCounts() with stale component init values.
                if (data.unreadCount > 0 && !state._countsInitialized) {
                    state.unreadCount = data.unreadCount;
                }
                if (data.totalCount > 0) state.totalCount = data.totalCount;
            }
        },

        /**
         * Return current state for a source (initializing defaults if missing).
         */
        get(sourceId) {
            const key = String(sourceId);
            if (!this.sources[key]) {
                this.init(sourceId);
            }
            return this.sources[key];
        },

        /**
         * Update name/domain metadata without touching toggle flags.
         */
        updateMeta(sourceId, { sourceName, sourceDomain } = {}) {
            const key = String(sourceId);
            if (!this.sources[key]) {
                this.init(sourceId, { sourceName, sourceDomain });
                return;
            }
            const state = this.sources[key];
            if (sourceName !== undefined) state.sourceName = sourceName;
            if (sourceDomain !== undefined) state.sourceDomain = sourceDomain;
        },

        /**
         * Optimistic toggle for immediate UI updates.
         * @param {number|string} sourceId
         * @param {'isSourceFavorited'|'isSourceWatched'|'isSourceDisabled'} key
         */
        toggle(sourceId, key) {
            const state = this.sources[String(sourceId)];
            if (state) {
                state[key] = !state[key];
            }
        },

        set(sourceId, key, value) {
            const state = this.sources[String(sourceId)];
            if (state) {
                state[key] = value;
            }
        },

        revert(sourceId, key) {
            this.toggle(sourceId, key);
        },

        incrementCount(sourceId) {
            this.totalUnread++;
            const state = this.sources[String(sourceId)];
            if (state) {
                state.unreadCount++;
                state.totalCount++;
            }
        },

        decrementUnread(sourceId, amount = 1) {
            this.totalUnread = Math.max(0, this.totalUnread - amount);
            const state = this.sources[String(sourceId)];
            if (state) {
                state.unreadCount = Math.max(0, state.unreadCount - amount);
            }
        },

        markAsRead(sourceId) {
            const state = this.sources[String(sourceId)];
            if (state) {
                this.totalUnread = Math.max(0, this.totalUnread - (state.unreadCount || 0));
                state.unreadCount = 0;
            }
        },

        initCounts(countsMap) {
            Object.entries(countsMap).forEach(([id, counts]) => {
                const state = this.sources[String(id)];
                if (state) {
                    state.unreadCount = counts.unread ?? state.unreadCount ?? 0;
                    state._countsInitialized = true;
                    // Only overwrite totalCount if incoming value is non-zero,
                    // otherwise keep existing value (prevents sidebar's stale 0 from erasing viewer's correct count)
                    if ((counts.total ?? 0) > 0) {
                        state.totalCount = counts.total;
                    }
                } else {
                    this.init(id, { unreadCount: counts.unread ?? 0, totalCount: counts.total ?? 0 });
                    this.sources[String(id)]._countsInitialized = true;
                }
            });
        },

        getTotalUnread() {
            return Object.values(this.sources).reduce(
                (sum, s) => sum + (s.unreadCount || 0), 0
            );
        },

        getTotalCount() {
            return Object.values(this.sources).reduce(
                (sum, s) => sum + (s.totalCount || 0), 0
            );
        },

        setupListeners() {
            Livewire.on('business.list.status.changed', (payloadData) => {
                console.log('🔥 [business.list.status.changed] Received payload:', payloadData);
                const payload = Array.isArray(payloadData) ? payloadData[0] : payloadData;
                const { action, ids, data } = payload || {};
                console.log('🔥 [business.list.status.changed] Parsed:', { action, ids, data });
                if (!ids || !Array.isArray(ids)) return;

                ids.forEach(id => {
                    const key = String(id);
                    if (!this.sources[key]) return;

                    if (action === 'items_mute_toggled' || action === 'items_disable_toggled') {
                        this.set(id, 'isSourceDisabled', data.isSourceDisabled || data.isDisabled);
                    }
                    if (action === 'items_penalized_toggled') {
                        this.set(id, 'isSourcePenalized', Boolean(data?.isSourcePenalized));
                    }
                    if (action === 'items_favorite_toggled') {
                        this.set(id, 'isSourceFavorited', data.isFavorite);
                    }
                    if (action === 'items_watchlist_toggled') {
                        this.set(id, 'isSourceWatched', data.isWatchlistActive);
                    }
                    if (action === 'items_meta_updated') {
                        this.updateMeta(id, {
                            sourceName: data.name || undefined,
                            sourceDomain: data.domain || undefined
                        });
                    }
                });

                if (action === 'items_read') {
                    if (data?.source_id && (!ids || ids.length === 0)) {
                        // Bulk mark-all-read for a single source
                        this.markAsRead(data.source_id);
                    } else if (data?.source_id && ids && Array.isArray(ids)) {
                        this.decrementUnread(data.source_id, ids.length);
                    } else if (!data?.source_id && (!ids || ids.length === 0)) {
                        // Bulk mark-all-read across all sources
                        this.totalUnread = 0;
                        Object.keys(this.sources).forEach(id => {
                            if (this.sources[id]) {
                                this.sources[id].unreadCount = 0;
                            }
                        });
                    }
                }
            });

            // Source-specific "mark all as read" dispatched by GlobalMarkReadHandler
            Livewire.on('business.source.marked_read', (payload) => {
                const data = Array.isArray(payload) ? payload[0] : payload;
                const sourceId = data?.sourceId;
                if (sourceId) {
                    this.markAsRead(sourceId);
                }
            });

            Livewire.on('business.update.status.changed', (...args) => {
                const processPayload = (payload) => {
                    if (!payload) return;
                    if (Array.isArray(payload)) {
                        payload.forEach(processPayload);
                        return;
                    }
                    const { action, ids, data } = payload;
                    if (action === 'items_read' && data?.source_id) {
                        this.decrementUnread(data.source_id, Array.isArray(ids) ? ids.length : 1);
                    }
                };
                args.forEach(processPayload);
            });

            Livewire.on('ui.init.source.counts', (data) => {
                console.log('ui.init.source.counts EVENT:', data);
                const counts = data?.counts || (Array.isArray(data) ? data[0]?.counts || data[0] : data);
                this.initCounts(counts);
            });

            // Rollback events
            Livewire.on('disable-toggle-failed', (data) => {
                const payload = Array.isArray(data) ? data[0] : data;
                if (payload?.sourceId) {
                    this.revert(payload.sourceId, 'isSourceDisabled');
                }
            });

            Livewire.on('favorite-toggle-failed', (data) => {
                const payload = Array.isArray(data) ? data[0] : data;
                if (payload?.sourceId) {
                    this.revert(payload.sourceId, 'isSourceFavorited');
                }
            });

            Livewire.on('watchlist-toggle-failed', (data) => {
                const payload = Array.isArray(data) ? data[0] : data;
                if (payload?.sourceId) {
                    this.revert(payload.sourceId, 'isSourceWatched');
                }
            });

            Livewire.on('less-toggle-failed', (data) => {
                const payload = Array.isArray(data) ? data[0] : data;
                if (payload?.sourceId) {
                    this.revert(payload.sourceId, 'isSourcePenalized');
                }
            });

            Livewire.on('rename-failed', (data) => {
                const payload = Array.isArray(data) ? data[0] : data;
                if (payload?.sourceId) {
                    const updateData = {};
                    if (payload.oldName !== undefined) updateData.sourceName = payload.oldName;
                    if (payload.oldDomain !== undefined) updateData.sourceDomain = payload.oldDomain;
                    this.updateMeta(payload.sourceId, updateData);
                }
            });

            Livewire.on('source.update.completed', (data) => {
                const payload = Array.isArray(data) ? data[0] : data;
                if (payload?.sourceId) {
                    const updateData = {};
                    if (payload.sourceName !== undefined) updateData.sourceName = payload.sourceName;
                    if (payload.sourceDomain !== undefined) updateData.sourceDomain = payload.sourceDomain;
                    this.updateMeta(payload.sourceId, updateData);
                }
            });
        }
    };
}
