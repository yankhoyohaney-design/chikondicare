/**
 * The ONLY place the frontend talks to the backend.
 *
 * Every screen calls api.get / post / put / patch / del with a path such as
 * '/patients/5'. This module adds the backend's address, sends JSON,
 * attaches the CSRF token to anything that changes data, and turns error
 * responses into an ApiError the screens can show.
 */

// The backend lives next to the frontend: /chikondicare/frontend/js/core/api.js -> /chikondicare/backend/public/api
export const API_BASE = new URL('../../../backend/public/api', import.meta.url).href.replace(/\/$/, '');

let csrfToken = null;
export function setCsrf(token) { csrfToken = token; }

/** An error answer from the API: status 401/403/404/409/422/500 (403 with code "csrf" = expired security token), a message, and per-field errors for 422. */
export class ApiError extends Error {
    constructor(status, body) {
        super((body && body.error) || `Request failed (${status}).`);
        this.status = status;
        this.code = (body && body.code) || null;
        this.errors = (body && body.errors) || {};
    }
}

function buildUrl(path, query) {
    const url = new URL(API_BASE + path);
    Object.entries(query || {}).forEach(([k, v]) => {
        if (v !== undefined && v !== null && v !== '') url.searchParams.set(k, v);
    });
    return url.href;
}

/** Hooks the app installs: what to do when the session is gone or a password change is required. */
export const handlers = { unauthenticated: null, passwordChange: null };

async function request(method, path, { query, body, passive } = {}) {
    const headers = { Accept: 'application/json' };
    if (body !== undefined) headers['Content-Type'] = 'application/json';
    if (method !== 'GET' && csrfToken) headers['X-CSRF-Token'] = csrfToken;

    let res;
    try {
        res = await fetch(buildUrl(path, query), {
            method, headers, credentials: 'same-origin', cache: 'no-store',
            body: body !== undefined ? JSON.stringify(body) : undefined,
        });
    } catch (e) {
        throw new ApiError(0, { error: 'Cannot reach the server. Check that Apache and MySQL are running.', code: 'network' });
    }

    if (res.status === 204) return null;
    const data = await res.json().catch(() => null);
    if (res.ok) return data;

    const err = new ApiError(res.status, data);
    // Session expired / not logged in: send the user to the login screen (except for the login call itself).
    if (res.status === 401 && err.code !== 'login_failed' && handlers.unauthenticated && !passive) handlers.unauthenticated(err);
    if (res.status === 403 && err.code === 'password_change_required' && handlers.passwordChange) handlers.passwordChange();
    throw err;
}

export const api = {
    get:   (path, query, opts = {}) => request('GET', path, { query, ...opts }),
    post:  (path, body = {})        => request('POST', path, { body }),
    put:   (path, body = {})        => request('PUT', path, { body }),
    patch: (path, body = {})        => request('PATCH', path, { body }),
    del:   (path)                   => request('DELETE', path),
    /** Address of a file the browser downloads directly (PDF / Excel reports). */
    fileUrl: (path, query)          => buildUrl(path, query),
};
