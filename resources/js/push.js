// "Notifications" switch (components/push-toggle.blade.php): asks the browser for permission,
// subscribes through the service worker with the club's public VAPID key, and saves the
// subscription on the server (POST /push/subscription). Turning it off unsubscribes here and
// tells the server. On iPhone, web push works only in the app added to the home screen.

let token = '';
const csrf = () => token || document.querySelector('meta[name="csrf-token"]')?.content || '';

function keyBytes(base64url) {
    const padded = (base64url + '='.repeat((4 - (base64url.length % 4)) % 4)).replace(/-/g, '+').replace(/_/g, '/');
    return Uint8Array.from(atob(padded), (c) => c.charCodeAt(0));
}

async function call(url, method, body) {
    const response = await fetch(url, {
        method,
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
        body: JSON.stringify(body),
    });
    if (!response.ok) throw new Error(String(response.status));
}

// The page's service worker, running. If it was never set up (it failed to load, e.g. a certificate
// the browser does not trust), try once more now so the reason shows as an error, and give up after
// a while instead of the switch waiting for ever.
async function workerReady() {
    if (!(await navigator.serviceWorker.getRegistration())) {
        const script = document.body?.dataset.sw;
        if (!script) throw new Error('no service worker on this page');
        await navigator.serviceWorker.register(script);
    }
    return Promise.race([
        navigator.serviceWorker.ready,
        new Promise((_, fail) => { setTimeout(() => fail(new Error('service worker not ready')), 15000); }),
    ]);
}

export const pushSupported = () => 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;

// Sign-out on this phone: stop the last person's notifications coming here.
export async function stopPushOnThisDevice(url) {
    if (!pushSupported()) return;
    try {
        const registration = await navigator.serviceWorker.getRegistration();
        const subscription = await registration?.pushManager.getSubscription();
        if (!subscription) return;
        if (url) await call(url, 'DELETE', { endpoint: subscription.endpoint }).catch(() => {});
        await subscription.unsubscribe();
    } catch { /* nothing to undo */ }
}

export function pushToggle({ key, subscribeUrl, csrf: formToken }) {
    token = formToken || token;

    return {
        supported: pushSupported(),
        // iPhone/iPad in Safari (not added to the home screen): push needs the installed app.
        needsInstall: /iP(hone|ad|od)/.test(navigator.userAgent) && !window.matchMedia('(display-mode: standalone)').matches,
        permission: pushSupported() ? Notification.permission : 'default',
        on: false,
        busy: false,
        failed: false,

        async init() {
            if (!this.supported) return;
            const registration = await navigator.serviceWorker.getRegistration();
            this.on = Boolean(await registration?.pushManager.getSubscription()) && this.permission === 'granted';
        },

        async toggle() {
            if (this.busy) return;
            this.busy = true;
            this.failed = false;
            try {
                if (this.on) {
                    await stopPushOnThisDevice(subscribeUrl);
                    this.on = false;
                } else {
                    this.permission = await Notification.requestPermission();
                    if (this.permission !== 'granted') return;
                    const registration = await workerReady();
                    const subscription = (await registration.pushManager.getSubscription())
                        ?? (await registration.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: keyBytes(key) }));
                    const json = subscription.toJSON();
                    const encoding = (PushManager.supportedContentEncodings || ['aes128gcm']).includes('aes128gcm') ? 'aes128gcm' : 'aesgcm';
                    await call(subscribeUrl, 'POST', { endpoint: json.endpoint, keys: json.keys, content_encoding: encoding });
                    this.on = true;
                }
            } catch {
                this.failed = true;
            } finally {
                this.busy = false;
            }
        },
    };
}
