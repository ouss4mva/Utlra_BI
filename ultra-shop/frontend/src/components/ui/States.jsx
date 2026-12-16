import { Link } from 'react-router';

/** Bloc gris animé à la place d'un contenu qui arrive. Réserve la place (pas de décalage). */
export function Skeleton({ width = '100%', height = '1em', className = '', style }) {
    return <span className={`skeleton ${className}`.trim()} style={{ width, height, ...style }} aria-hidden="true" />;
}

/** Plusieurs lignes de texte en attente. */
export function SkeletonText({ lines = 3 }) {
    return (
        <span className="skeleton-text" aria-hidden="true">
            {Array.from({ length: lines }, (_, i) => <Skeleton key={i} width={i === lines - 1 ? '60%' : '100%'} />)}
        </span>
    );
}

/** Zone en cours de chargement : annoncée une fois aux lecteurs d'écran. */
export function LoadingRegion({ label = 'Loading…', children }) {
    return (
        <div className="loading-region" aria-busy="true">
            <span className="visually-hidden" role="status">{label}</span>
            {children}
        </div>
    );
}

/** Rien à afficher : titre, texte, action facultative. */
export function EmptyState({ title, children, action = null, className = '' }) {
    return (
        <div className={`empty-state ${className}`.trim()}>
            <p className="empty-title"><strong>{title}</strong></p>
            {children && <div className="empty-text">{children}</div>}
            {action && <div className="empty-action">{action}</div>}
        </div>
    );
}

/** Erreur de chargement : message de l'API, et possibilité de réessayer. */
export function ErrorState({ title = 'Something went wrong', message, onRetry = null, home = false }) {
    return (
        <div className="error-state" role="alert">
            <p className="empty-title">{title}</p>
            {message && <p className="empty-text">{message}</p>}
            <div className="empty-action">
                {onRetry && <button type="button" className="button button-secondary" onClick={onRetry}>Try again</button>}
                {home && <Link className="button button-link" to="/">Back to home</Link>}
            </div>
        </div>
    );
}

/** Fil d'Ariane. items : [{ to, label }] ; le dernier est la page courante. */
export function Breadcrumbs({ items }) {
    return (
        <nav className="breadcrumb" aria-label="Breadcrumb">
            <ol>
                {items.map((item, i) => (
                    <li key={`${item.label}-${i}`}>
                        {i < items.length - 1 ? <Link to={item.to}>{item.label}</Link> : <span aria-current="page">{item.label}</span>}
                    </li>
                ))}
            </ol>
        </nav>
    );
}
