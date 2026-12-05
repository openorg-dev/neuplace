let synced = false;

export function syncUserTimezone() {
    if (synced) return;
    synced = true;

    const meta = document.querySelector('meta[name="user-timezone"]');
    if (!meta) return;

    let browserTz = '';
    try {
        browserTz = Intl.DateTimeFormat().resolvedOptions().timeZone || '';
    } catch (e) {
        return;
    }

    const currentTz = (meta.getAttribute('content') || '').trim();
    if (!browserTz || browserTz === currentTz) return;

    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    if (!csrf) return;

    fetch('/me/timezone', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': csrf,
            'X-Requested-With': 'XMLHttpRequest',
        },
        body: JSON.stringify({ timezone: browserTz }),
        credentials: 'same-origin',
    })
        .then((res) => {
            if (res.ok) {
                meta.setAttribute('content', browserTz);
            }
        })
        .catch(() => {});
}
