import { useCallback, useRef, useState } from 'react';

/**
 * Envoi d'une action à l'API avec : état "en cours" (bouton désactivé), protection contre le double clic
 * (un seul envoi à la fois, même si le bouton est cliqué deux fois avant le rendu), erreurs par champ
 * (422 "fields"), message de réussite ou d'échec (409 : le message du serveur).
 *
 *   const save = useAction();
 *   await save.run(() => api(...), 'Saved.');   // renvoie le résultat, ou undefined en cas d'échec
 *   onError(message, err) : appelé en cas d'échec (ex. 409 : la page relit la ressource et affiche le message)
 */
export function useAction() {
    const busyRef = useRef(false);
    const [state, setState] = useState({ busy: false, error: null, fields: {}, success: null });

    const run = useCallback(async (send, success = null, onError = null) => {
        if (busyRef.current) {
            return undefined;
        }
        busyRef.current = true;
        setState({ busy: true, error: null, fields: {}, success: null });
        try {
            const result = await send();
            setState({ busy: false, error: null, fields: {}, success: typeof success === 'function' ? success(result) : success });
            return result;
        } catch (err) {
            const fields = err.fields || {};
            const listed = Object.values(fields).filter(Boolean);
            const error = err.status === 422 && listed.length > 0
                ? `Please correct: ${listed.join(' ')}`
                : (err.message || 'Something went wrong.');
            setState({ busy: false, error, fields, success: null });
            if (onError) onError(error, err);
            return undefined;
        } finally {
            busyRef.current = false;
        }
    }, []);

    const reset = useCallback(() => setState({ busy: false, error: null, fields: {}, success: null }), []);

    return { ...state, run, reset };
}
