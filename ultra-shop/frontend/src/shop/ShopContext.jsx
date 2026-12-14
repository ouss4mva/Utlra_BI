import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState } from 'react';
import { api } from '../api/client.js';
import { useAuth } from '../auth/AuthContext.jsx';
import { boot } from '../boot.js';

/*
 * État de la boutique partagé par toutes les pages : devise d'affichage et nombre d'articles du panier.
 * Les règles sont appliquées par PHP (CurrencyContext, CartService) ; React ne garde que les valeurs renvoyées.
 */
const ShopContext = createContext(null);

export function ShopProvider({ children }) {
    const [currency, setCurrencyState] = useState(boot.currency);
    const [cartCount, setCartCount] = useState(boot.cartCount);
    const { user } = useAuth();
    const userId = user?.id ?? null;
    const firstUser = useRef(userId);

    // Connexion : la devise par défaut peut changer (pays du client), le panier reste.
    // Déconnexion : la session est détruite, le panier avec elle.
    useEffect(() => {
        if (userId === firstUser.current) {
            return;
        }
        firstUser.current = userId;
        api('/currencies').then(({ current }) => setCurrencyState(current)).catch(() => {});
        api('/cart').then((cart) => setCartCount(cart.item_count)).catch(() => {});
    }, [userId]);

    /** POST /api/v1/currency (CSRF) : la session garde le choix, les pages rechargent leurs prix. */
    const setCurrency = useCallback(async (code) => {
        const { current } = await api('/currency', { method: 'POST', body: { currency: code } });
        setCurrencyState(current);
        return current;
    }, []);

    // Tiroir du panier (en-tête, ajout depuis la fiche produit)
    const [cartOpen, setCartOpen] = useState(false);
    const openCart = useCallback(() => setCartOpen(true), []);
    const closeCart = useCallback(() => setCartOpen(false), []);

    const value = useMemo(
        () => ({
            currency, currencies: boot.currencies, setCurrency, cartCount, setCartCount,
            cartOpen, openCart, closeCart, freeShippingFrom: boot.freeShippingFrom[currency] ?? null,
        }),
        [currency, setCurrency, cartCount, cartOpen, openCart, closeCart],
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
