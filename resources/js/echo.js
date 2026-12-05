import Echo from 'laravel-echo';

import Pusher from 'pusher-js';
window.Pusher = Pusher;


const isSecurePage = window.location.protocol === 'https:';
const metaReverbKey = document.querySelector('meta[name="reverb-key"]')?.getAttribute('content')?.trim();
const reverbKey = metaReverbKey || import.meta.env.VITE_REVERB_APP_KEY;
const reverbHost = import.meta.env.VITE_REVERB_HOST || window.location.hostname;
const reverbPort = import.meta.env.VITE_REVERB_PORT || window.location.port || (isSecurePage ? 443 : 80);
const reverbScheme = import.meta.env.VITE_REVERB_SCHEME || (isSecurePage ? 'https' : 'http');

// BUILD_VERSION: 1.0.3 - Fixed Mixed Content / Scheme Mismatch
if (isSecurePage && reverbScheme === 'http') {
    console.warn('⚠️ MIXED CONTENT WARNING: You are on an HTTPS page but Reverb is configured for HTTP. The browser will force WSS and likely fail.');
}

window.Echo = new Echo({
    broadcaster: 'reverb',
    key: reverbKey,
    wsHost: reverbHost,
    wsPort: reverbPort,
    wssPort: reverbPort,
    forceTLS: reverbScheme === 'https',
    enabledTransports: ['ws', 'wss'],
    auth: {
        headers: {
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        },
    },
});


window.Echo.connector.pusher.connection.bind('error', (err) => {
    console.error('Reverb connection error:', err);
});

// ── Graceful Reconnect ──────────────────────────────────────────
let reconnectAttempts = 0;
const MAX_RECONNECT_ATTEMPTS = 3;

window.Echo.connector.pusher.connection.bind('disconnected', () => {
    reconnectAttempts++;
    console.warn(`🔄 Reverb disconnected (attempt ${reconnectAttempts}/${MAX_RECONNECT_ATTEMPTS})`);

    // During a CE update the Updates page shows its own restart state; keep
    // reconnecting, but without the toast.
    if (!window.__ceUpdateInProgress) {
        showReconnectToast('Connection lost, reconnecting...');
    }
    
    if (reconnectAttempts <= MAX_RECONNECT_ATTEMPTS) {
        setTimeout(() => {
            window.Echo.connector.pusher.connect();
        }, 3000 * reconnectAttempts); // Progressive backoff: 3s, 6s, 9s
    }
});

window.Echo.connector.pusher.connection.bind('connected', () => {
    if (reconnectAttempts > 0) {
        console.log('✅ Reverb reconnected');
        reconnectAttempts = 0;
        hideReconnectToast();
    }
});

window.Echo.connector.pusher.connection.bind('unavailable', () => {
    if (window.__ceUpdateInProgress) {
        return;
    }

    console.warn('⚠️ Reverb unavailable after max retries, reloading page...');
    showReconnectToast('Reconnection failed, reloading page...');
    setTimeout(() => window.location.reload(), 3000);
});

// ── Toast helpers (DOM-only, no DB writes) ──────────────────────
function showReconnectToast(message) {
    let toast = document.getElementById('reverb-reconnect-toast');
    if (!toast) {
        toast = document.createElement('div');
        toast.id = 'reverb-reconnect-toast';
        // Use system warning toast Tailwind classes for aesthetics
        toast.className = 'min-w-64 px-2 py-2 min-h-[60px] rounded-full flex items-center justify-between space-x-4 shadow-xl backdrop-blur-xl border border-white/5 transition-all duration-300 bg-amber-400/25 text-amber-100';
        // Use inline styles for layout to bypass Tailwind purging issues
        toast.style.cssText = `
            position: fixed; top: 1.5rem; left: 50%; transform: translateX(-50%); z-index: 999999;
            animation: slideDown 0.3s ease-out;
        `;
        
        const contentDiv = document.createElement('div');
        contentDiv.className = 'flex items-center space-x-3';
        
        const iconDiv = document.createElement('div');
        iconDiv.className = 'flex items-center justify-center p-2 rounded-full bg-amber-400/20 text-amber-400';
        
        const spinner = document.createElement('div');
        spinner.style.cssText = `
            width: 20px; height: 20px; border: 2px solid rgba(251,191,36,0.3);
            border-top-color: #fbbf24; border-radius: 50%;
            animation: spin 0.8s linear infinite;
        `;
        iconDiv.appendChild(spinner);
        contentDiv.appendChild(iconDiv);

        const textDiv = document.createElement('div');
        const text = document.createElement('span');
        text.id = 'reverb-reconnect-text';
        text.className = 'font-medium text-sm';
        textDiv.appendChild(text);
        contentDiv.appendChild(textDiv);
        
        toast.appendChild(contentDiv);

        if (!document.getElementById('reverb-reconnect-styles')) {
            const style = document.createElement('style');
            style.id = 'reverb-reconnect-styles';
            style.textContent = `
                @keyframes slideDown { from { transform: translate(-50%, -1rem); opacity: 0; } to { transform: translate(-50%, 0); opacity: 1; } }
                @keyframes spin { to { transform: rotate(360deg); } }
            `;
            document.head.appendChild(style);
        }
        document.body.appendChild(toast);
    }
    document.getElementById('reverb-reconnect-text').textContent = message;
    toast.style.display = 'flex';
}

function hideReconnectToast() {
    const toast = document.getElementById('reverb-reconnect-toast');
    if (toast) {
        toast.style.opacity = '0';
        toast.style.transform = 'translate(-50%, -1rem)';
        setTimeout(() => toast.style.display = 'none', 300);
    }
}
