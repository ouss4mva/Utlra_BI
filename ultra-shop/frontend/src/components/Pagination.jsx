import { Link } from 'react-router';

/** Pagination : liens qui gardent tous les filtres de l'URL et ne changent que "page". basePath : page cible. */
export default function Pagination({ meta, searchParams, basePath = '/shop' }) {
    if (!meta || meta.pages <= 1) {
        return null;
    }
    const linkTo = (page) => {
        const params = new URLSearchParams(searchParams);
        if (page === 1) params.delete('page');
        else params.set('page', String(page));
        const qs = params.toString();
        return qs ? `${basePath}?${qs}` : basePath;
    };

    const pages = [];
    for (let p = 1; p <= meta.pages; p++) {
        // Toujours la première, la dernière et deux pages autour de la page courante
        if (p === 1 || p === meta.pages || Math.abs(p - meta.page) <= 2) pages.push(p);
        else if (pages[pages.length - 1] !== '…') pages.push('…');
    }

    return (
        <nav className="pagination" aria-label="Pagination">
            {meta.page > 1 && <Link to={linkTo(meta.page - 1)} rel="prev">← Previous</Link>}
            {pages.map((p, i) => (p === '…'
                ? <span key={`gap-${i}`} className="muted">…</span>
                : <Link key={p} to={linkTo(p)} className={p === meta.page ? 'is-current' : ''} aria-current={p === meta.page ? 'page' : undefined}>{p}</Link>
            ))}
            {meta.page < meta.pages && <Link to={linkTo(meta.page + 1)} rel="next">Next →</Link>}
        </nav>
    );
}
