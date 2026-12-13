import { boot } from '../boot.js';

/*
 * Client de l'API PHP (/api/v1). Enveloppe unique :
 *   {"ok":true,"data":...}  ou  {"ok":false,"error":"...","fields":{...}}
 */

const UNSAFE_METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];

let csrfToken = boot.csrfToken;
let onUnauthorized = null;

/** Erreur renvoyée par l'API : message, statut HTTP, erreurs par champ. */
export class ApiError extends Error {
    constructor(message, status, fields = {}, retryAfter = null) {
        super(message);
        this.name = 'ApiError';
        this.status = status;
        this.fields = fields;
        this.retryAfter = retryAfter;
    }
}

/** Le jeton change à la connexion : l'API renvoie le nouveau dans csrf_token. */
export function setCsrfToken(token) {
    if (typeof token === 'string' && token !== '') {
        csrfToken = token;
    }
}

/** Jeton courant (champ caché d'un formulaire). */
export function getCsrfToken() {
    return csrfToken;
}

/** Appelé sur un 401 (session expirée) : l'AuthProvider oublie le client. */
export function setUnauthorizedHandler(handler) {
    onUnauthorized = handler;
}

async function send(path, { method = 'GET', body, signal } = {}) {
    const headers = { Accept: 'application/json' };
    if (UNSAFE_METHODS.includes(method)) {
        headers['X-CSRF-Token'] = csrfToken;
    }
    if (body !== undefined) {
        headers['Content-Type'] = 'application/json';
    }

    let response;
    try {
        response = await fetch(`${boot.basePath}/api/v1${path}`, {
            method,
            headers,
            body: body === undefined ? undefined : JSON.stringify(body),
            credentials: 'same-origin',
            signal,
        });
    } catch (error) {
        if (error.name === 'AbortError') {
            throw error;
        }
        throw new ApiError('Network error. Please check your connection.', 0);
    }

    let payload = null;
    try {
        payload = await response.json();
    } catch {
        // corps vide ou non JSON
    }
    if (payload?.ok === true) {
        return payload;
    }
    throw new ApiError(
        payload?.error || `Request failed (${response.status})`,
        response.status,
        payload?.fields || {},
        response.headers.get('Retry-After'),
    );
}

/** Appel de l'API : renvoie "data" ou lève une ApiError. */
export async function api(path, options = {}) {
    return (await request(path, options)).data;
}

/** Comme api(), pour une liste paginée : renvoie { data, meta }. */
export async function apiWithMeta(path, options = {}) {
    const { data, meta = null } = await request(path, options);
    return { data, meta };
}

/** Enveloppe complète. 419 (session expirée, jeton périmé) : nouveau jeton puis un seul nouvel essai. */
async function request(path, options) {
    try {
        return await send(path, options);
    } catch (error) {
        if (!(error instanceof ApiError)) {
            throw error;
        }
        if (error.status === 401 && onUnauthorized) {
            onUnauthorized();
        }
        if (error.status !== 419) {
            throw error;
        }
        const { data } = await send('/csrf');
        setCsrfToken(data.token);
        return send(path, options);
    }
}
