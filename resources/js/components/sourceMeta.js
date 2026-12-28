export default function (Alpine) {
    Alpine.data(
        "sourceMeta",
        (initialName, initialDomain, sourceId = null, editable, initialSlug = null, toggleViewer = false, isFavorite = false, isDisabled = false, isWatched = false, unreadCount = 0, avatarUrl = null, maxLength = 20, totalCount = 0, isPreview = false) => ({
        id: sourceId,
        slug: initialSlug,
        editable: editable,
        toggleViewer: !!toggleViewer,
        initialAvatarUrl: avatarUrl,
        maxLength: maxLength,
        isPreview: isPreview,

        // Reactive local properties synced from store via effect()
        name: initialName || '',
        domain: initialDomain || '',
        isFavorite: !!isFavorite,
        isDisabled: !!isDisabled,
        isWatched: !!isWatched,
        unreadCount: unreadCount || 0,
        totalCount: totalCount || 0,

        _stopEffect: null,

        // Dynamic bindings (updated via Blade $watch)
        _dynamicName: initialName,
        _dynamicDomain: initialDomain,

        destroy() {
            if (this._stopEffect) {
                Alpine.release(this._stopEffect);
                this._stopEffect = null;
            }
        },

        init() {
            if (this.id && !this.isPreview) {
                Alpine.store('sourceState').init(this.id, {
                    isSourceFavorited: isFavorite,
                    isSourceWatched: isWatched,
                    isSourceDisabled: isDisabled,
                    sourceName: initialName,
                    sourceDomain: initialDomain,
                    unreadCount: unreadCount,
                    totalCount: totalCount
                });

                // Use Alpine.effect instead of getters so dependency tracking reliably updates local properties.
                this._stopEffect = Alpine.effect(() => {
                    const state = Alpine.store('sourceState').sources[String(this.id)];
                    if (state) {
                        this.name = state.sourceName || this._dynamicName || '';
                        this.domain = state.sourceDomain || this._dynamicDomain || '';
                        this.isFavorite = !!state.isSourceFavorited;
                        this.isDisabled = !!state.isSourceDisabled;
                        this.isWatched = !!state.isSourceWatched;
                        this.unreadCount = state.unreadCount ?? 0;
                        this.totalCount = state.totalCount ?? 0;
                    }
                });
            }
        },

            openViewer() {
                if (this.toggleViewer && this.slug) {
                    const item = {
                        type: "list",
                        title: this.name || "Latest",
                        sourceId: this.id,
                        source: {
                            id: this.id,
                            slug: this.slug,
                            name: this.name,
                            domain: this.domain,
                            avatar_url: this.resolvedAvatarUrl,
                            metrics: {
                                unread_count: this.unreadCount,
                                total_count: this.totalCount
                            }
                        },
                        sourceSlug: this.slug,
                        context: "sources",
                        url: "/sources/" + this.slug + "/viewer",
                    };

                    Livewire.dispatch("ui.stack.push", item);
                }
            },

            get truncatedName() {
                if (!this.name) return "";
                if (this.maxLength === null || this.maxLength === undefined || this.name.length <= this.maxLength) {
                    return this.name;
                }
                return this.name.substring(0, this.maxLength) + "...";
            },

            get resolvedAvatarUrl() {
                if (this.initialAvatarUrl) return this.initialAvatarUrl;
                if (!this.domain && !this.name) return null;
                // Channel domains look like "youtube.com/channel/{id}"; a site icon would be the same for all of them.
                if (/^(www\.)?(youtube\.com|youtu\.be)(\/|$)/i.test(this.domain || '')) {
                    return null;
                }
                const encodedName = encodeURIComponent(this.name || 'Unknown');
                const baseUrl = `https://unavatar.io/${this.domain || 'no-domain'}`;
                const fallback = `https://ui-avatars.com/api/?name=${encodedName}&background=27272a&color=fff`;
                return `${baseUrl}?fallback=${encodeURIComponent(fallback)}`;
            }
        })
    );
}
