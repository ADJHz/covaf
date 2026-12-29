const GET_CACHE_LIMIT = 40;
const MAX_GET_CACHE_TTL_MS = 30_000;
const getCache = new Map();
const inFlightGets = new Map();
let getCacheGeneration = 0;

function getGetRequest(path) {
    const baseUrl = globalThis.location?.href ?? 'http://localhost/';
    const url = new URL(path, baseUrl);
    const origin = new URL(baseUrl).origin;
    if (url.origin !== origin) {
        return null;
    }

    return { key: url.href, url };
}

function isCacheableReferenceRead(url) {
    return ['api/admin/roles', 'api/admin/permissions', 'api/admin/settings'].includes(url.pathname.slice(1))
        || (url.pathname === '/api/billing/catalogs' && url.searchParams.has('catalog') && url.searchParams.has('page'));
}

function copyJsonValue(value) {
    if (typeof globalThis.structuredClone === 'function') {
        return globalThis.structuredClone(value);
    }

    return JSON.parse(JSON.stringify(value));
}

function rememberGet(key, value, ttlMs) {
    getCache.delete(key);
    getCache.set(key, { value: copyJsonValue(value), expiresAt: Date.now() + ttlMs });

    while (getCache.size > GET_CACHE_LIMIT) {
        getCache.delete(getCache.keys().next().value);
    }
}

export function invalidateGetCache() {
    getCacheGeneration += 1;
    getCache.clear();
    inFlightGets.clear();
}

export async function cachedGet(path, ttlMs, loader, { signal } = {}) {
    const requestParts = getGetRequest(path);
    if (!requestParts) {
        return loader();
    }

    const { key, url } = requestParts;
    const ttl = Math.min(MAX_GET_CACHE_TTL_MS, Number(ttlMs));
    const cacheable = isCacheableReferenceRead(url) && Number.isFinite(ttl) && ttl > 0;
    if (signal?.aborted) {
        throw new DOMException('The request was aborted.', 'AbortError');
    }

    if (cacheable) {
        const cached = getCache.get(key);
        if (cached && cached.expiresAt > Date.now()) {
            getCache.delete(key);
            getCache.set(key, cached);
            return copyJsonValue(cached.value);
        }
        if (cached) {
            getCache.delete(key);
        }
    }

    if (cacheable && !signal && inFlightGets.has(key)) {
        return copyJsonValue(await inFlightGets.get(key));
    }

    const generation = getCacheGeneration;
    const flightPromise = Promise.resolve()
        .then(loader)
        .then((value) => {
            if (cacheable && generation === getCacheGeneration && !signal?.aborted) {
                rememberGet(key, value, ttl);
            }
            return value;
        });

    if (cacheable && !signal) {
        inFlightGets.set(key, flightPromise);
    }

    try {
        const value = await flightPromise;
        return cacheable ? copyJsonValue(value) : value;
    } finally {
        if (cacheable && !signal && inFlightGets.get(key) === flightPromise) {
            inFlightGets.delete(key);
        }
    }
}

async function fetchGet(path, signal) {
    const response = await fetch(path, {
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin',
        signal,
    });
    if (!response.ok) {
        throw new Error(`La solicitud no pudo completarse (${response.status})`);
    }

    return response.json();
}

export async function apiGet(path, fallback = null, { signal, cacheTtlMs = 0 } = {}) {
    try {
        return await cachedGet(path, cacheTtlMs, () => fetchGet(path, signal), { signal });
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
    invalidateGetCache();
    return response.status === 204 ? null : response.json();
}
