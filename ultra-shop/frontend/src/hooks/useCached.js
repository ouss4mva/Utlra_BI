import { useEffect, useState } from 'react';
import { api } from '../api/client.js';

/*
 * Lecture GET d'une ressource qui ne change pas pendant la visite (filtres du catalogue, pays) :
 * une seule requête partagée par l'en-tête, le pied de page et les pages. Erreur : null (l'appelant se replie).
 */
const cache = new Map();

export function useCached(path) {
    const [data, setData] = useState(() => cache.get(path)?.value ?? null);

    useEffect(() => {
        let active = true;
        let entry = cache.get(path);
        if (!entry) {
            entry = { value: null, promise: api(path).then((value) => { entry.value = value; return value; }).catch(() => { cache.delete(path); return null; }) };
            cache.set(path, entry);
        }
        entry.promise.then((value) => active && setData(value));
        return () => {
            active = false;
        };
    }, [path]);

    return data;
}
