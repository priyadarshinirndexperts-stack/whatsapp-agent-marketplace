const PUSHED_IDS_KEY = 'wamp_pushed_notification_ids';
let swRegistrationPromise = null;

function getServiceWorkerRegistration() {
    if (!('serviceWorker' in navigator)) {
        return Promise.resolve(null);
    }

    if (!swRegistrationPromise) {
        swRegistrationPromise = navigator.serviceWorker
            .register('/sw.js')
            .then(() => navigator.serviceWorker.ready)
            .catch(() => null);
    }

    return swRegistrationPromise;
}

function wasAlreadyPushed(id) {
    if (!id) {
        return false;
    }

    try {
        const stored = JSON.parse(localStorage.getItem(PUSHED_IDS_KEY) || '[]');
        return Array.isArray(stored) && stored.includes(id);
    } catch {
        return false;
    }
}

function markAsPushed(id) {
    if (!id) {
        return;
    }

    try {
        const stored = JSON.parse(localStorage.getItem(PUSHED_IDS_KEY) || '[]');
        const next = Array.isArray(stored) ? stored.filter((item) => item !== id) : [];
        next.push(id);
        localStorage.setItem(PUSHED_IDS_KEY, JSON.stringify(next.slice(-100)));
    } catch {
        // Ignore storage quota / private-mode errors.
    }
}

function showInAppToast({ title, body, url, severity }) {
    if (!document.body) {
        return;
    }

    let container = document.getElementById('wamp-toast-container');
    if (!container) {
        container = document.createElement('div');
        container.id = 'wamp-toast-container';
        container.className = 'fixed bottom-4 right-4 z-50 flex max-w-sm flex-col gap-2';
        document.body.appendChild(container);
    }

    const accent = severity === 'urgent'
        ? 'border-rose-300 bg-white'
        : severity === 'warning'
            ? 'border-amber-300 bg-white'
            : 'border-emerald-300 bg-white';

    const dot = severity === 'urgent'
        ? 'bg-rose-500'
        : severity === 'warning'
            ? 'bg-amber-500'
            : 'bg-emerald-500';

    const toast = document.createElement('a');
    toast.href = url || '/dashboard';
    toast.className = `flex items-start gap-3 rounded-xl border ${accent} p-4 shadow-lg transition hover:bg-slate-50`;

    const indicator = document.createElement('span');
    indicator.className = `mt-1.5 h-2 w-2 shrink-0 rounded-full ${dot}`;

    const content = document.createElement('div');
    content.className = 'min-w-0 flex-1';

    const heading = document.createElement('p');
    heading.className = 'text-xs font-semibold text-slate-900';
    heading.textContent = title || 'Workspace Alert';

    content.appendChild(heading);

    if (body) {
        const text = document.createElement('p');
        text.className = 'mt-0.5 line-clamp-2 text-xs text-slate-600';
        text.textContent = body;
        content.appendChild(text);
    }

    toast.appendChild(indicator);
    toast.appendChild(content);
    container.appendChild(toast);

    setTimeout(() => {
        toast.remove();
    }, 6500);
}

async function showBrowserNotification({ id, title, body, url, severity }) {
    if (!id || wasAlreadyPushed(id)) {
        return;
    }

    markAsPushed(id);
    showInAppToast({ title, body, url, severity });

    if (typeof Notification === 'undefined' || Notification.permission !== 'granted') {
        return;
    }

    const options = {
        body: body || '',
        tag: `wamp-${id}`,
        data: { url: url || '/dashboard' },
    };

    const registration = await getServiceWorkerRegistration();
    if (registration && typeof registration.showNotification === 'function') {
        await registration.showNotification(title || 'Workspace Alert', options);
        return;
    }

    const notification = new Notification(title || 'Workspace Alert', options);
    notification.onclick = () => {
        window.focus();
        if (url) {
            window.location.href = url;
        }
        notification.close();
    };
}

async function requestBrowserPermission() {
    if (typeof Notification === 'undefined') {
        return 'unsupported';
    }

    if (Notification.permission === 'granted') {
        getServiceWorkerRegistration();
        return 'granted';
    }

    if (Notification.permission !== 'default') {
        return Notification.permission;
    }

    try {
        const result = await Notification.requestPermission();
        if (result === 'granted') {
            getServiceWorkerRegistration();
        }
        return result;
    } catch {
        return Notification.permission;
    }
}

window.enableWorkspacePush = requestBrowserPermission;

if (typeof Notification !== 'undefined') {
    if (Notification.permission === 'granted') {
        getServiceWorkerRegistration();
    } else if (Notification.permission === 'default') {
        requestBrowserPermission().then((result) => {
            if (result === 'default') {
                document.addEventListener('click', () => {
                    requestBrowserPermission();
                }, { once: true });
            }
        });
    }
}

window.addEventListener('workspace-push-notification', (event) => {
    const detail = Array.isArray(event.detail) ? event.detail[0] : event.detail;
    if (detail && typeof detail === 'object') {
        showBrowserNotification(detail);
    }
});
