// Shared state for the "..." row action menu (swipe-to-reveal on mobile, inline cluster on desktop).
// Used by Sources rows (sourceListItem) and Update rows (inline x-data) through withRowActions().

const BUTTON = 40; // px: Flux default square button (resources/views/flux/button/index.blade.php)
const GAP = 8; // px: gap-2 between buttons
const PAD = 36; // px: with 3 buttons the open offset is 180, the value the swipe was tuned with
const SWIPE_OPEN_THRESHOLD = 40; // px: dragged past this from closed, the menu opens
const SWIPE_CLOSE_MARGIN = 40; // px: dragged back by this from open, the menu closes
const SWIPE_FLICK_VELOCITY = 0.5; // px/ms
const SWIPE_ROW_SHIFT = 12; // px: how far the row shifts left when fully open

/**
 * @param {{ buttonCount?: number }} opts
 * @returns {object} plain object holding getters and methods; compose it with withRowActions(), never spread it
 */
export function rowActionsState(opts = {}) {
    const buttonCount = opts.buttonCount ?? 3;
    const openOffset = buttonCount * (BUTTON + GAP) + PAD;

    return {
        showActions: false,
        touchStartX: 0,
        touchStartY: 0,
        swipeOffset: 0,
        isSwiping: false,
        isScrolling: false,

        get isMobileViewport() {
            return window.innerWidth < 768;
        },

        reducedMotion: window.matchMedia('(prefers-reduced-motion: reduce)').matches,

        get swipeProgress() {
            return Math.min(1, this.swipeOffset / openOffset);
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
            const shift = (this.swipeOffset / openOffset) * SWIPE_ROW_SHIFT;
            return `transform: translate3d(${-shift}px, 0, 0); opacity: ${1 - this.swipeProgress * 0.2}; --swipe-open: ${openOffset}px; --swipe-progress: ${this.swipeProgress}; transition: ${this.settleTransition(['transform', 'opacity', '--swipe-progress'])};`;
        },

        // The same small shift as rowStyle, and the content fades in front of the buttons, as on Sources rows. `inset` is the
        // width already kept free at the right of the faded element (e.g. the "..." column), in px.
        fadeStyle(inset = 0) {
            if (!this.isMobileViewport) return '';
            const shift = (this.swipeOffset / openOffset) * SWIPE_ROW_SHIFT;
            return `transform: translate3d(${-shift}px, 0, 0); --swipe-edge: 0px; --swipe-open: ${Math.max(0, openOffset - inset)}px; --swipe-progress: ${this.swipeProgress}; transition: ${this.settleTransition(['transform', '--swipe-progress'])};`;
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
            this.swipeOffset = openOffset;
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

            let targetOffset = this.showActions ? openOffset + diffX : diffX;
            if (targetOffset < 0) targetOffset = 0;
            // Rubber-band resistance past the open offset
            if (targetOffset > openOffset) {
                targetOffset = openOffset + (targetOffset - openOffset) * 0.25;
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
                this.swipeOffset < openOffset - SWIPE_CLOSE_MARGIN ? this.closeActions() : this.openActions();
            } else {
                this.swipeOffset > SWIPE_OPEN_THRESHOLD ? this.openActions() : this.closeActions();
            }
        },
    };
}

/**
 * Adds the row-actions state to `base` and returns `base`. Property descriptors are copied,
 * not values, so the getters (rowStyle, isMobileViewport, swipeProgress) stay live.
 * Never replace this with an object spread: a spread calls every getter once and freezes it.
 */
export function withRowActions(base, opts = {}) {
    return Object.defineProperties(base, Object.getOwnPropertyDescriptors(rowActionsState(opts)));
}

export default function (Alpine) {
    Alpine.data('rowActions', (opts = {}) => rowActionsState(opts));
}
