import { useEffect, useState } from 'react';
import { api } from '../api/client.js';

/**
 * Lecture GET d'une ressource de l'API : { data, error, loading }.
 * path = null : rien n'est chargé. La requête est annulée si le composant disparaît.
 */
export function useApi(path) {
    const [state, setState] = useState({ data: null, error: null, loading: path !== null });

    useEffect(() => {
        if (path === null) {
            setState({ data: null, error: null, loading: false });
            return undefined;
        }
        const controller = new AbortController();
        // Nouvelle ressource : on n'affiche pas les données de la précédente (ex. villes d'un autre pays)
        setState({ data: null, error: null, loading: true });
        api(path, { signal: controller.signal })
            .then((data) => setState({ data, error: null, loading: false }))
            .catch((error) => {
                if (error.name !== 'AbortError') {
                    setState({ data: null, error, loading: false });
                }
            });
        return () => controller.abort();
    }, [path]);

    return state;
}
