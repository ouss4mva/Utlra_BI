import { Link } from 'react-router';
import { usePageTitle } from '../hooks/usePageTitle.js';

/** Page introuvable (route inconnue, ressource absente ou appartenant à un autre client). */
export default function NotFoundPage() {
    usePageTitle('Page not found');
    return (
        <section className="error-page">
            <p className="error-code">404</p>
            <h1>Page not found</h1>
            <p className="muted">The page you are looking for does not exist or has moved.</p>
            <p className="error-actions">
                <Link className="button" to="/">Back to home</Link>
                <Link className="button button-link" to="/shop">Browse the shop</Link>
            </p>
        </section>
    );
}
