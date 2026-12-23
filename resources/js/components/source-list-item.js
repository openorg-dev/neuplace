import { withRowActions } from "./row-actions";

export default function (Alpine) {
    Alpine.data("sourceListItem", (id, initiallyMuted, initiallyFavorite, initiallyWatched = false, sourceName = '', sourceDomain = '', buttonCount = 3) => withRowActions({
        id,
        get isSourceDisabled() {
            return Alpine.store('sourceState').get(this.id).isSourceDisabled;
        },
        get isFavorite() {
            return Alpine.store('sourceState').get(this.id).isSourceFavorited;
        },
        get isWatched() {
            return Alpine.store('sourceState').get(this.id).isSourceWatched;
        },
        selected: false,
        isDeleted: false,
        isDisabled: false,

        //open: false,
        loading: false,
        hasLoadedOnce: false,
        shouldMount: false,
        pressed: false,
        shown: false,

        get count() {
            return Alpine.store('sourceState').get(this.id);
        },

        get hasUnread() {
            return this.count.unreadCount > 0;
        },

        get open() {
            return Alpine.store("sourceAccordion")?.isOpen(this.id) ?? false;
        },

        init() {
            this._cleanups = [];

            Alpine.store('sourceState').init(this.id, {
                isSourceFavorited: initiallyFavorite,
                isSourceWatched: initiallyWatched,
                isSourceDisabled: initiallyMuted,
                sourceName: sourceName,
                sourceDomain: sourceDomain
            });
        },

        markAsDeleted() {
            this.isDeleted = true;
            this.isDisabled = true;

            setTimeout(() => {
                if (this.$el && this.$el.parentNode) {
                    this.$el.style.display = "none";
                }
            }, 2000);
        },

        toggleFavorite() {
            Alpine.store('sourceState').toggle(this.id, 'isSourceFavorited');
            Livewire.dispatch("toggle-favorite", { sourceId: this.id });
        },

        toggleDisable() {
            const nextState = !(Alpine.store('sourceState').get(this.id)?.isSourceDisabled ?? false);
            Alpine.store('sourceState').toggle(this.id, 'isSourceDisabled');
            Alpine.store('toastCenter')?.show({
                message: nextState ? 'Source disabled' : 'Source enabled',
                style: 'success',
            });
            Livewire.dispatch("toggle-disable", { sourceId: this.id });
        },

        toggleWatchlist() {
            Alpine.store('sourceState').toggle(this.id, 'isSourceWatched');
            Livewire.dispatch("toggle-watchlist", { sourceId: this.id });
        },

        destroy() {
            if (this._cleanups) {
                this._cleanups.forEach(cleanup => cleanup());
                this._cleanups = [];
            }
        },
    }, { buttonCount }));
}
