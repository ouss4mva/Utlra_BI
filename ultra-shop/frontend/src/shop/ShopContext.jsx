import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState } from 'react';
import { api } from '../api/client.js';
import { useAuth } from '../auth/AuthContext.jsx';
import { boot } from '../boot.js';

/*
 * État de la boutique partagé par toutes les pages : devise d'affichage.
 * La règle (choix en session, sinon pays du client, sinon EUR) est appliquée par PHP (CurrencyContext) ;
 * React ne garde que la valeur renvoyée.
 */
const ShopContext = createContext(null);

export function ShopProvider({ children }) {
    const [currency, setCurrencyState] = useState(boot.currency);
    const { user } = useAuth();
    const userId = user?.id ?? null;
    const firstUser = useRef(userId);

    // Connexion ou déconnexion : la devise par défaut peut changer (pays du client)
    useEffect(() => {
        if (userId === firstUser.current) {
            return;
        }
        firstUser.current = userId;
        api('/currencies').then(({ current }) => setCurrencyState(current)).catch(() => {});
    }, [userId]);

    /** POST /api/v1/currency (CSRF) : la session garde le choix, les pages rechargent leurs prix. */
    const setCurrency = useCallback(async (code) => {
        const { current } = await api('/currency', { method: 'POST', body: { currency: code } });
        setCurrencyState(current);
        return current;
    }, []);

    const value = useMemo(
        () => ({ currency, currencies: boot.currencies, setCurrency }),
        [currency, setCurrency],
    );
    return <ShopContext.Provider value={value}>{children}</ShopContext.Provider>;
}

export function useShop() {
    const context = useContext(ShopContext);
    if (context === null) {
        throw new Error('useShop must be used inside <ShopProvider>');
    }
    return context;
}
