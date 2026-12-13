/*
 * Données injectées par PHP dans la coquille HTML (app/Views/spa.php) :
 * dossier de base, jeton CSRF, client connecté (profil public, sans mot de passe), devise d'affichage.
 */
function readBoot() {
    const el = document.getElementById('ultra-boot');
    try {
        return JSON.parse(el?.textContent || '{}');
    } catch {
        return {};
    }
}

const data = readBoot();

export const boot = Object.freeze({
    appName: data.appName || 'Ultra',
    basePath: data.basePath || '',
    csrfToken: data.csrfToken || '',
    user: data.user || null,
    currency: data.currency || 'EUR',
    currencies: Array.isArray(data.currencies) ? data.currencies : [],
});

/** URL d'un fichier de public/ : asset('img/logo.svg') -> "/ultra-shop/assets/img/logo.svg" */
export function asset(path) {
    return `${boot.basePath}/assets/${path.replace(/^\/+/, '')}`;
}
