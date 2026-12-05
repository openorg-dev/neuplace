const SWIPE_OPEN_OFFSET = 180;
const SWIPE_FLICK_VELOCITY = 0.5; // px/ms
const SWIPE_ROW_SHIFT = 12; // px — how far the row shifts left when fully open

export default function (Alpine) {
    Alpine.data("sourceListItem", (id, initiallyMuted, initiallyFavorite, initiallyWatched = false, sourceName = '', sourceDomain = '') => ({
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
        showActions: false,
        touchStartX: 0,
        touchStartY: 0,
        swipeOffset: 0,
        isSwiping: false,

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

        // --- Swipe-to-reveal (mobile, iOS Mail style) ---
        // The row shifts left with the finger; action buttons reveal from right to left in the gap.

        get isMobileViewport() {
            return window.innerWidth < 768;
        },

        reducedMotion: window.matchMedia('(prefers-reduced-motion: reduce)').matches,

        get swipeProgress() {
            return Math.min(1, this.swipeOffset / SWIPE_OPEN_OFFSET);
        },

        // Smooth deceleration on open, snappier on close.
        settleTransition(properties) {
            if (this.isSwiping) return 'none';
            if (this.reducedMotion) return properties.map(p => `${p} 120ms linear`).join(', ');
            const curve = this.showActions
                ? '460ms cubic-bezier(0.16, 1, 0.3, 1)'
                : '300ms cubic-bezier(0.32, 0.72, 0, 1)';
            return properties.map(p => `${p} ${curve}`).join(', ');
        },

        // Row shifts slightly so avatar and name stay visible; name fades near buttons via CSS mask (.source-swipe-row, app.css).
        get rowStyle() {
            if (!this.isMobileViewport) return '';
            const shift = (this.swipeOffset / SWIPE_OPEN_OFFSET) * SWIPE_ROW_SHIFT;
            return `transform: translate3d(${-shift}px, 0, 0); opacity: ${1 - this.swipeProgress * 0.2}; --swipe-progress: ${this.swipeProgress}; transition: ${this.settleTransition(['transform', 'opacity', '--swipe-progress'])};`;
        },

        // index: counted from right (0 = rightmost), so the rightmost button appears first.
        actionStyle(index) {
            if (!this.isMobileViewport) return '';
            const start = index * 38;
            const p = Math.max(0, Math.min(1, (this.swipeOffset - start) / 58));
            const delay = !this.isSwiping && this.showActions && !this.reducedMotion ? index * 28 : 0;
            const transform = this.reducedMotion
                ? 'none'
                : `translate3d(${(1 - p) * 14}px, 0, 0) scale(${0.6 + p * 0.4})`;
            return `transform: ${transform}; opacity: ${p}; transition: ${this.settleTransition(['transform', 'opacity'])}; transition-delay: ${delay}ms;`;
        },

        openActions() {
            this.showActions = true;
            this.swipeOffset = SWIPE_OPEN_OFFSET;
        },

        closeActions() {
            this.showActions = false;
            this.swipeOffset = 0;
        },

        handleTouchStart(e) {
            this.touchStartX = e.touches[0].clientX;
            this.touchStartY = e.touches[0].clientY;
            this.isSwiping = false;
            this.isScrolling = false;
            this._velocitySamples = [{ x: this.touchStartX, t: e.timeStamp }];
        },

        handleTouchMove(e) {
            if (this.isScrolling) return;
            let diffX = this.touchStartX - e.touches[0].clientX;
            let diffY = Math.abs(this.touchStartY - e.touches[0].clientY);
    
            if (!this.isSwiping && diffY > 10) {
                this.isScrolling = true;
                return;
            }
    
            if (!this.isSwiping) {
                if (this.showActions) {
                    // If open, allow swiping in any horizontal direction
                    if (Math.abs(diffX) > 10) this.isSwiping = true;
                } else {
                    // If closed, only allow swiping left
                    if (diffX > 10) this.isSwiping = true;
                }
            }
    
            if (!this.isSwiping) return;
    
            e.stopPropagation();
            if (e.cancelable) {
                e.preventDefault();
            }
    
            // Keep last ~80ms of movement to measure release velocity
            this._velocitySamples.push({ x: e.touches[0].clientX, t: e.timeStamp });
            const cutoff = e.timeStamp - 80;
            while (this._velocitySamples.length > 2 && this._velocitySamples[0].t < cutoff) {
                this._velocitySamples.shift();
            }

            let targetOffset = this.showActions ? SWIPE_OPEN_OFFSET + diffX : diffX;
            if (targetOffset < 0) targetOffset = 0;
            // Rubber-band resistance past the open offset
            if (targetOffset > SWIPE_OPEN_OFFSET) {
                targetOffset = SWIPE_OPEN_OFFSET + (targetOffset - SWIPE_OPEN_OFFSET) * 0.25;
            }
            this.swipeOffset = targetOffset;
        },

        handleTouchEnd(e) {
            if (!this.isSwiping) {
                return;
            }

            e.stopPropagation();
            this.isSwiping = false;

            // px/ms, positive = left. A fast flick decides regardless of distance threshold.
            const samples = this._velocitySamples || [];
            const first = samples[0];
            const last = samples[samples.length - 1];
            const velocity = first && last && last.t > first.t ? (first.x - last.x) / (last.t - first.t) : 0;

            if (velocity > SWIPE_FLICK_VELOCITY) {
                this.openActions();
            } else if (velocity < -SWIPE_FLICK_VELOCITY) {
                this.closeActions();
            } else if (this.showActions) {
                this.swipeOffset < 140 ? this.closeActions() : this.openActions();
            } else {
                this.swipeOffset > 40 ? this.openActions() : this.closeActions();
            }
        }
    }));
}
