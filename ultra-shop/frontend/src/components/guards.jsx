import { Navigate, Outlet, useLocation, useSearchParams } from 'react-router';
import { useAuth } from '../auth/AuthContext.jsx';
import NotFoundPage from '../pages/NotFoundPage.jsx';
import { safeNext } from '../utils/safeNext.js';

/*
 * Gardes de navigation. Elles ne font que guider l'affichage :
 * la vraie protection est côté PHP (AuthMiddleware, AdminMiddleware sur l'API, SpaController pour /admin).
 */

/** Pages réservées aux clients connectés : sinon /login?next=<page demandée>. */
export function RequireAuth() {
    const { user } = useAuth();
    const location = useLocation();
    if (!user) {
        return <Navigate to={loginPath(location)} replace />;
    }
    return <Outlet />;
}

/**
 * Espace admin : visiteur -> connexion ; client non admin -> la page 404 ordinaire
 * (comme PHP : on ne révèle pas l'existence de l'espace admin).
 */
export function RequireAdmin({ children }) {
    const { user } = useAuth();
    const location = useLocation();
    if (!user) {
        return <Navigate to={loginPath(location)} replace />;
    }
    return user.role === 'admin' ? children : <NotFoundPage />;
}

function loginPath(location) {
    const next = encodeURIComponent(location.pathname + location.search).replace(/%2F/g, '/');
    return `/login?next=${next}`;
}

/** Pages réservées aux visiteurs (/login, /register) : un client connecté part vers next ou /account. */
export function RequireGuest() {
    const { user } = useAuth();
    const [params] = useSearchParams();
    if (user) {
        return <Navigate to={safeNext(params.get('next'))} replace />;
    }
    return <Outlet />;
}
