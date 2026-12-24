export async function apiGet(path, fallback = null) {
    try {
        const response = await fetch(path, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
        });
        if (!response.ok) return fallback;
        return await response.json();
    } catch {
        return fallback;
    }
}

export async function apiSend(path, method, payload) {
    const response = await fetch(path, {
        method,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
        },
        body: payload ? JSON.stringify(payload) : undefined,
    });
    if (!response.ok) {
        throw new Error(`La solicitud no pudo completarse (${response.status})`);
    }
    return response.status === 204 ? null : response.json();
}
