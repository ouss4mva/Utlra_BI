import { useEffect } from 'react';
import { boot } from '../boot.js';

/** Titre de l'onglet : "Sign in — Ultra" (titre seul de l'appli si vide). */
export function usePageTitle(title) {
    useEffect(() => {
        document.title = title ? `${title} — ${boot.appName}` : boot.appName;
    }, [title]);
}
