import { Navigate, Outlet, useLocation, useSearchParams } from 'react-router';
import { useAuth } from '../auth/AuthContext.jsx';
import { safeNext } from '../utils/safeNext.js';

/*
 * Gardes de navigation. Elles ne font que guider l'affichage :
 * la vraie protection est côté PHP (AuthMiddleware, AdminMiddleware sur l'API).
 */

/** Pages réservées aux clients connectés : sinon /login?next=<page demandée>. */
export function RequireAuth() {
    const { user } = useAuth();
    const location = useLocation();
    if (!user) {
        const next = encodeURIComponent(location.pathname + location.search).replace(/%2F/g, '/');
        return <Navigate to={`/login?next=${next}`} replace />;
    }
    return <Outlet />;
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
