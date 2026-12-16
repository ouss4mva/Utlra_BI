import { Link } from 'react-router';

/**
 * Pagination : liens qui gardent tous les filtres de l'URL et ne changent que "page". basePath : page cible.
 * Première, dernière et deux pages autour de la page courante ; cibles de 44 px.
 */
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
        if (p === 1 || p === meta.pages || Math.abs(p - meta.page) <= 2) pages.push(p);
        else if (pages[pages.length - 1] !== '…') pages.push('…');
    }

    return (
        <nav className="pagination" aria-label="Pagination">
            {meta.page > 1
                ? <Link className="pagination-step" to={linkTo(meta.page - 1)} rel="prev">← <span>Previous</span></Link>
                : <span className="pagination-step is-disabled" aria-hidden="true">← <span>Previous</span></span>}
            <ol className="pagination-pages">
                {pages.map((p, i) => (
                    <li key={p === '…' ? `gap-${i}` : p}>
                        {p === '…'
                            ? <span className="pagination-gap" aria-hidden="true">…</span>
                            : <Link to={linkTo(p)} className={p === meta.page ? 'is-current' : ''} aria-current={p === meta.page ? 'page' : undefined} aria-label={`Page ${p}`}>{p}</Link>}
                    </li>
                ))}
            </ol>
            {meta.page < meta.pages
                ? <Link className="pagination-step" to={linkTo(meta.page + 1)} rel="next"><span>Next</span> →</Link>
                : <span className="pagination-step is-disabled" aria-hidden="true"><span>Next</span> →</span>}
        </nav>
    );
}
