import { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react';
import { api, ApiError, setCsrfToken, setUnauthorizedHandler } from '../api/client.js';
import { boot } from '../boot.js';

/*
 * Client connecté côté React. La vérité reste côté PHP (session) :
 * ce contexte ne garde que le profil public renvoyé par l'API.
 */
const AuthContext = createContext(null);

export function AuthProvider({ children }) {
    const [user, setUser] = useState(boot.user);

    useEffect(() => {
        setUnauthorizedHandler(() => setUser(null));
        return () => setUnauthorizedHandler(null);
    }, []);

    /** Relit le client depuis la session PHP (null si déconnecté). */
    const refresh = useCallback(async () => {
        try {
            const me = await api('/auth/me');
            setUser(me);
            return me;
        } catch (error) {
            if (error instanceof ApiError && error.status === 401) {
                setUser(null);
                return null;
            }
            throw error;
        }
    }, []);

    /** Connexion ou inscription : nouveau jeton CSRF et profil. */
    const openSession = useCallback(async (path, body) => {
        try {
            const data = await api(path, { method: 'POST', body });
            setCsrfToken(data.csrf_token);
            setUser(data.user);
            return data.user;
        } catch (error) {
            // 409 : déjà connecté (autre onglet) -> on reprend la session existante
            if (error instanceof ApiError && error.status === 409 && error.message === 'Already authenticated') {
                return refresh();
            }
            throw error;
        }
    }, [refresh]);

    const login = useCallback((email, password) => openSession('/auth/login', { email, password }), [openSession]);
    const register = useCallback((form) => openSession('/auth/register', form), [openSession]);

    const logout = useCallback(async () => {
        try {
            await api('/auth/logout', { method: 'POST' });
            setUser(null);
        } catch {
            // Échec : on relit l'état réel de la session (encore connecté ou non)
            await refresh().catch(() => setUser(null));
            return;
        }
        // Session détruite : jeton neuf pour les prochains formulaires
        try {
            const { token } = await api('/csrf');
            setCsrfToken(token);
        } catch {
            // le prochain POST récupérera un jeton (419 puis nouvel essai)
        }
    }, [refresh]);

    const value = useMemo(
        () => ({ user, isAdmin: user?.role === 'admin', login, register, logout, refresh }),
        [user, login, register, logout, refresh],
    );
    return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth() {
    const context = useContext(AuthContext);
    if (context === null) {
        throw new Error('useAuth must be used inside <AuthProvider>');
    }
    return context;
}
