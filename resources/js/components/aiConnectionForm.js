export default function aiConnectionForm(config) {
    return {
        provider: config.provider,
        action: config.action,
        dialog: config.dialog,
        initialUrl: config.url ?? '',
        initialModel: config.model ?? '',

        apiKey: '',
        url: config.url ?? '',
        model: config.model ?? '',
        busy: false,
        // A local model can take a while to answer, so its window closes and the row shows the progress.
        inBackground: false,

        models: [],
        loadingModels: false,
        modelsMessage: null,
        lastQueriedUrl: '',
        requestToken: 0,

        // Examples shown in empty fields can look like real values.
        get incomplete() {
            return config.required.some((field) => this[field].trim() === '');
        },

        get missingSavedModel() {
            return (
                this.action === 'updateConnection' &&
                this.initialModel !== '' &&
                this.models.length > 0 &&
                ! this.models.includes(this.initialModel)
            );
        },

        open() {
            if (this.action !== 'updateConnection' || this.provider !== 'ollama') {
                return;
            }

            const next = this.url.trim();
            if (next !== '') {
                this.fetchModels(next);
            }
        },

        onUrlInput() {
            this.requestToken++;
            this.models = [];
            this.modelsMessage = null;
            this.loadingModels = false;
            this.lastQueriedUrl = '';
        },

        onUrlChange() {
            const next = this.url.trim();
            if (next === '') {
                this.onUrlInput();
                return;
            }

            if (next === this.lastQueriedUrl) {
                return;
            }

            this.fetchModels(next);
        },

        fetchModels(targetUrl) {
            const token = ++this.requestToken;
            this.lastQueriedUrl = targetUrl;
            this.loadingModels = true;
            this.modelsMessage = null;

            this.$wire
                .listModels(targetUrl)
                .then((res) => {
                    if (token !== this.requestToken) return;
                    if (! this.$el.closest('dialog')?.open) return;
                    if (this.url.trim() !== targetUrl) return;

                    this.loadingModels = false;
                    const list = Array.isArray(res?.models) ? res.models : [];
                    this.models = list;
                    this.modelsMessage = res?.message ?? null;

                    if (list.length > 0) {
                        const keepSaved = this.action === 'updateConnection' && this.model === this.initialModel;
                        if (this.model !== '' && (list.includes(this.model) || keepSaved)) {
                            // Keep the typed or saved model chosen.
                        } else if (list.length === 1) {
                            this.model = list[0];
                        } else {
                            this.model = '';
                        }

                        this.$nextTick(() => {
                            if (this.$refs.modelSelect) {
                                this.$refs.modelSelect.value = this.model;
                            }
                        });
                    }
                })
                .catch(() => {
                    if (token !== this.requestToken) return;
                    this.loadingModels = false;
                });
        },

        submit() {
            this.busy = true;
            this.inBackground = config.background ?? false;
            if (this.inBackground) {
                this.announce(this.provider);
                this.$dispatch('modal-close', { name: this.dialog });
            }

            this.$wire[this.action](this.provider, this.apiKey, this.url, this.model).finally(() => {
                this.busy = false;
                // The form now shows its own result; do not repeat the list's note below it.
                this.modelsMessage = null;
                if (this.inBackground) {
                    // After a failure the window opens again with what was typed.
                    this.inBackground = false;
                    this.announce(null);
                } else if (! this.$el.closest('dialog')?.open) {
                    this.reset();
                }
            });
        },

        // On window: the form is gone from the page once the provider is connected.
        announce(provider) {
            window.dispatchEvent(new CustomEvent('ai-connecting', { detail: provider }));
        },

        closed() {
            if (! this.inBackground) {
                this.reset();
            }
        },

        reset() {
            this.apiKey = '';
            this.url = this.initialUrl;
            this.model = this.initialModel;
            this.busy = false;
            this.requestToken++;
            this.models = [];
            this.modelsMessage = null;
            this.loadingModels = false;
            this.lastQueriedUrl = '';
            this.$wire.resetModalErrors(this.provider);
        },
    };
}
