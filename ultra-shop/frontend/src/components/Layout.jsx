import { useEffect } from 'react';
import { Outlet, useLocation } from 'react-router';
import CartDrawer from './CartDrawer.jsx';
import ErrorBoundary from './ErrorBoundary.jsx';
import Footer from './Footer.jsx';
import Header from './Header.jsx';

/** Gabarit commun : lien d'évitement, en-tête, page courante, pied de page, panier rapide. */
export default function Layout() {
    const { pathname } = useLocation();

    // Nouvelle page : retour en haut
    useEffect(() => {
        window.scrollTo(0, 0);
    }, [pathname]);

    return (
        <>
            <Header />
            <main id="main" className="container site-main" tabIndex={-1}>
                <ErrorBoundary resetKey={pathname}>
                    <Outlet />
                </ErrorBoundary>
            </main>
            <Footer />
            <CartDrawer />
        </>
    );
}
