import { useEffect, useState } from 'react';
import { apiWithMeta } from '../api/client.js';

/**
 * Lecture GET d'une ressource de l'API : { data, meta, error, loading } (meta : pagination d'une liste).
 * path = null : rien n'est chargé. La requête est annulée si le composant disparaît.
 * keepPrevious : pendant la relecture (même ressource après une action), on garde les données affichées
 * au lieu de repasser par « Loading… » (la page reste montée, ses messages aussi).
 */
export function useApi(path, { keepPrevious = false } = {}) {
    const [state, setState] = useState({ data: null, meta: null, error: null, loading: path !== null });

    useEffect(() => {
        if (path === null) {
            setState({ data: null, meta: null, error: null, loading: false });
            return undefined;
        }
        const controller = new AbortController();
        // Nouvelle ressource : on n'affiche pas les données de la précédente (ex. villes d'un autre pays)
        setState((previous) => (keepPrevious ? { ...previous, error: null, loading: true } : { data: null, meta: null, error: null, loading: true }));
        apiWithMeta(path, { signal: controller.signal })
            .then(({ data, meta }) => setState({ data, meta, error: null, loading: false }))
            .catch((error) => {
                if (error.name !== 'AbortError') {
                    setState({ data: null, meta: null, error, loading: false });
                }
            });
        return () => controller.abort();
    }, [path, keepPrevious]);

    return state;
}
