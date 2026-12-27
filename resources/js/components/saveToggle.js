export default function saveToggle(config) {
    return {
        /* ========= PROPS ========= */
        id: config.id,
        initialSaved: config.isSaved ?? false,

        /* ========= STATE ========= */
        isSaved: false,
        isLoading: false,

        /* ========= LIFECYCLE ========= */
        _unsubs: [],

        destroy() {
            this._unsubs.forEach((off) => off?.());
            this._unsubs = [];
        },

        init() {
            this.isSaved = this.initialSaved;
            this._unsubs = [];

            // Backend → UI sync
            this._unsubs.push(Livewire.on(
                "business.update.status.changed",
                this.onStatusChanged.bind(this)
            ));

            this._unsubs.push(Livewire.on("save-toggle-failed", (data) => {
                const payload = Array.isArray(data) ? data[0] : data;
                if (payload?.updateId && String(payload.updateId) === String(this.id)) {
                    this.isSaved = !this.isSaved;
                    this.isLoading = false;
                }
            }));
        },

        toggle() {
            // 1. Optimistic UI
            this.isSaved = !this.isSaved;

            const payload = { updateId: this.id };

            if (window.self !== window.top) {
                // Inside iframe: forward event to parent window
                window.parent.postMessage(
                    {
                        type: "forward-event",
                        event: "toggle-save",
                        payload: payload,
                    },
                    window.location.origin
                );
            } else {
                Livewire.dispatch("toggle-save", payload);
            }
        },

        onStatusChanged({ action, ids, data }) {
            if (action !== "items_save_toggled") return;
            if (!ids || !ids.includes(this.id)) return;

            this.isSaved = !!data?.isSaved;
            this.isLoading = false;
        },
    };
}
