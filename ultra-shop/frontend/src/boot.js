/*
 * Données injectées par PHP dans la coquille HTML (app/Views/spa.php) :
 * dossier de base, jeton CSRF et client connecté (profil public, sans mot de passe).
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
});

/** URL d'un fichier de public/ : asset('img/logo.svg') -> "/ultra-shop/assets/img/logo.svg" */
export function asset(path) {
    return `${boot.basePath}/assets/${path.replace(/^\/+/, '')}`;
}
