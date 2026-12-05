export class SidebarNavStore {
    constructor(initialCounts = {}) {
        this.storeName = "sidebarNavStore";

        this.updatesCount = initialCounts.updatesCount || 0;
        this.savedCount = initialCounts.savedCount || 0;
        this.totalUpdate = initialCounts.totalUpdate || 0;

        // Store IDs in a Set for O(1) lookup
        this.favoriteIds = new Set(initialCounts.favoritesIds || []);

        this.init();
        this.setupEventListeners();
    }

    init() {
        if (typeof window.Alpine === 'undefined' || window.Alpine.store(this.storeName)) return;

        window.Alpine.store(this.storeName, {
            updatesCount: this.updatesCount,
            savedCount: this.savedCount,
            totalUpdate: this.totalUpdate,

            favoritesCount: this.favoriteIds.size,

            updateCounts: (newCounts) => this.updateCounts(newCounts),

            hasFavoriteId: (id) => this.favoriteIds.has(parseInt(id)),
        });
    }

    setupEventListeners() {
        if (this.eventsInitialized) return;

        Livewire.on("ui.update.sidebar.store", (data) => {
            this.updateCounts(data);
        });

        Livewire.on(
            "business.update.status.changed",
            (payload) => {
                const { action, ids, __bridged } = payload;
                
                // console.log(`[SidebarNavStore] ${__bridged ? 'BRIDGED' : 'LOCAL'} status:`, action, ids);

                if (action === "items_read") {
                    this.handleItemsRead(ids);
                }
            }
        );

        this.eventsInitialized = true;
    }

    updateCounts(newCounts) {
        if (typeof window.Alpine === 'undefined') return;
        const store = window.Alpine.store(this.storeName);

        if (newCounts.updatesCount !== undefined) {
            store.updatesCount = newCounts.updatesCount;
            this.updatesCount = newCounts.updatesCount; // Local sync
        }

        if (newCounts.savedCount !== undefined) {
            store.savedCount = newCounts.savedCount;
        }

        if (newCounts.totalUpdate !== undefined) {
            store.totalUpdate = newCounts.totalUpdate;
            this.totalUpdate = newCounts.totalUpdate;
        }

        if (newCounts.favoritesIds !== undefined) {
            this.favoriteIds = new Set(newCounts.favoritesIds);
            store.favoritesCount = this.favoriteIds.size;
        }
    }

    handleItemsRead(ids) {
        if (!Array.isArray(ids)) ids = [ids];

        if (typeof window.Alpine === 'undefined') return;
        const store = window.Alpine.store(this.storeName);

        ids.forEach((id) => {
            const intId = parseInt(id);

            if (store.updatesCount > 0) {
                store.updatesCount--;
            }

            if (this.favoriteIds.has(intId)) {

                this.favoriteIds.delete(intId);
                store.favoritesCount = this.favoriteIds.size;
            }
        });
    }

    incrementUpdates() {
        if (typeof window.Alpine !== 'undefined') {
            window.Alpine.store(this.storeName).updatesCount++;
        }
    }

    decrementUpdates() {
        if (typeof window.Alpine !== 'undefined') {
            const store = window.Alpine.store(this.storeName);
            if (store && store.updatesCount > 0) {
                store.updatesCount--;
            }
        }
    }

    decrementFavorites() {
        if (typeof window.Alpine !== 'undefined') {
            const store = window.Alpine.store(this.storeName);
            if (store && store.favoritesCount > 0) {
                store.favoritesCount--;
            }
        }
    }

    destroy() {
        if (typeof Livewire !== 'undefined') Livewire.off("ui.update.sidebar.store");
        if (typeof window.Alpine !== 'undefined') {
            delete window.Alpine.stores[this.storeName];
        }
    }
}
