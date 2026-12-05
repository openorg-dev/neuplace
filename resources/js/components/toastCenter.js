export default () => ({
    dynamicToasts: [],

    init() {
        const userId = document.querySelector('meta[name="user-id"]')?.content;

        // Dismiss the optimistic client toast when the server reports an error
        document.addEventListener('livewire:initialized', () => {
            if (!window.__toastDismissClientBound && window.Livewire) {
                window.__toastDismissClientBound = true;
                window.Livewire.on('ui.toast.dismiss-client', (data) => {
                    const payload = Array.isArray(data) ? data[0] : data;
                    const id = payload?.id ?? payload;
                    if (id && window.Alpine?.store('toastCenter')) {
                        window.Alpine.store('toastCenter').dismissToast(id);
                    }
                });
            }
        });
        
        if (userId && window.Echo) {
            window.Echo.private(`user.${userId}`)
                .listen('.NotificationCreated', (e) => {
                    const notif = e.notification || e;
                    if (notif && notif.display_mode === 'toast') {
                        this.addToast(notif);
                    }

                    // Background subject cleanup finished: pages holding titles in their own
                    // state (Spotlight loads once per page) reload. Filtered here so other
                    // notifications don't cost those pages a round trip.
                    if (notif?.type === 'update.clean_subjects.completed') {
                        window.Livewire?.dispatch('business.subjects.cleaned');
                    }
                });
        }
    },

    // Show an immediate client-side toast without waiting for the server
    show({ message, style = 'success', icon = null, id = null }) {
        const clientId = id || (`client-${Date.now()}-${Math.random().toString(36).slice(2, 7)}`);
        const resolvedIcon = icon || (
            style === 'success' ? 'check-circle-fill'
                : style === 'warning' ? 'warning-fill'
                : style === 'danger' ? 'x-circle-fill'
                : 'info-fill'
        );

        this.addToast({
            id: clientId,
            message,
            style,
            icon: resolvedIcon,
            html: null,
            _isClient: true,
        });

        return clientId;
    },

    addToast(notification) {
        if (notification.html && typeof notification.html === 'string') {
            if (notification.html.toLowerCase().includes('<script') || notification.html.toLowerCase().includes('onerror=')) {
                console.warn('Blocked potentially unsafe toast HTML');
                return;
            }
        }
        
        if (!this.dynamicToasts.find(t => t.id === notification.id)) {
            const ttl = notification._isClient ? 3300 : 5000;
            notification._timeoutId = setTimeout(() => this.dismissToast(notification.id), ttl);
            this.dynamicToasts.push(notification);
        }
    },

    dismissToast(id) {
        const idx = this.dynamicToasts.findIndex(t => String(t.id) === String(id));
        if (idx === -1) return;
        
        if (this.dynamicToasts[idx]._timeoutId) {
            clearTimeout(this.dynamicToasts[idx]._timeoutId);
        }
        
        this.dynamicToasts.splice(idx, 1);
    }
});
