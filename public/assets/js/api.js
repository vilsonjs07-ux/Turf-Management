/**
 * Mahix Turf - Vanilla JS API Client
 * Wraps fetch() with CSRF protection and uniform {success, data, error} handling.
 */

const MahixApi = (() => {
    let csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    function setCsrfToken(token) {
        if (typeof token === 'string' && token.length > 0) {
            csrfToken = token;
            const meta = document.querySelector('meta[name="csrf-token"]');
            if (meta) {
                meta.setAttribute('content', token);
            }
        }
    }

    async function request(url, options = {}) {
        const method = (options.method || 'GET').toUpperCase();
        const headers = new Headers(options.headers || {});
        headers.set('Accept', 'application/json');
        headers.set('X-Requested-With', 'XMLHttpRequest');

        if (method !== 'GET' && method !== 'HEAD') {
            if (csrfToken) {
                headers.set('X-CSRF-Token', csrfToken);
            }
            if (options.body && !(options.body instanceof FormData) && !headers.has('Content-Type')) {
                headers.set('Content-Type', 'application/json');
            }
        }

        const response = await fetch(url, {
            ...options,
            method,
            headers,
            credentials: 'same-origin',
        });

        let payload = null;
        try {
            payload = await response.json();
        } catch {
            throw new Error(`Unexpected server response (HTTP ${response.status}).`);
        }

        if (payload?.data?.csrf_token) {
            setCsrfToken(payload.data.csrf_token);
        }

        if (!response.ok || !payload?.success) {
            const err = new Error(payload?.error || `Request failed (HTTP ${response.status}).`);
            err.status = response.status;
            err.data = payload?.data || null;
            throw err;
        }

        return payload.data;
    }

    return {
        get: (url) => request(url, { method: 'GET' }),
        post: (url, body = {}) => request(url, {
            method: 'POST',
            body: body instanceof FormData ? body : JSON.stringify(body),
        }),
        setCsrfToken,
    };
})();
