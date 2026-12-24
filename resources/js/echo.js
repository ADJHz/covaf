import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

const appKey = import.meta.env.VITE_REVERB_APP_KEY;

window.Pusher = Pusher;

let echo = null;

if (typeof window !== 'undefined' && appKey && !appKey.startsWith('replace-with-')) {
    const isSecure = (import.meta.env.VITE_REVERB_SCHEME ?? window.location.protocol.slice(0, -1)) === 'https';
    const publicPort = Number(import.meta.env.VITE_REVERB_PORT ?? (isSecure ? 443 : 80));
    echo = new Echo({
        broadcaster: 'reverb',
        key: appKey,
        wsHost: import.meta.env.VITE_REVERB_HOST || 'covaf.edomex.com',
        wsPort: publicPort,
        wssPort: publicPort,
        forceTLS: isSecure,
        enabledTransports: ['ws', 'wss'],
        authEndpoint: '/broadcasting/auth',
        auth: {
            headers: {
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                'X-Requested-With': 'XMLHttpRequest',
            },
        },
    });

    window.Echo = echo;
}

export default echo;
