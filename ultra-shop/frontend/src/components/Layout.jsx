import { useEffect } from 'react';
import { Outlet, useLocation } from 'react-router';
import ErrorBoundary from './ErrorBoundary.jsx';
import Footer from './Footer.jsx';
import Header from './Header.jsx';

/** Gabarit commun : en-tête, page courante, pied de page. */
export default function Layout() {
    const { pathname } = useLocation();

    // Nouvelle page : retour en haut
    useEffect(() => {
        window.scrollTo(0, 0);
    }, [pathname]);

    return (
        <>
            <Header />
            <main className="container">
                <ErrorBoundary resetKey={pathname}>
                    <Outlet />
                </ErrorBoundary>
            </main>
            <Footer />
        </>
    );
}
