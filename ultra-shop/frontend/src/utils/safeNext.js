/**
 * Cible de redirection après connexion : un chemin interne uniquement.
 * Refuse "https://...", "//evil.example", "/\evil.example", les caractères de contrôle.
 */
export function safeNext(target, fallback = '/account') {
    if (typeof target !== 'string' || target === '' || target.length > 2000) {
        return fallback;
    }
    if (target[0] !== '/' || target[1] === '/' || target[1] === '\\') {
        return fallback;
    }
    if (/[\u0000-\u001F\u007F\\]/.test(target)) {
        return fallback;
    }
    return target;
}
