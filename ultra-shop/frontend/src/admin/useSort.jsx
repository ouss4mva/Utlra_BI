import { useState } from 'react';

/** Comparaison : nombres, textes (ordre naturel, sans casse), tableaux élément par élément ; vides à la fin. */
function compare(a, b) {
    const empty = (v) => v === null || v === undefined || v === '';
    if (empty(a) || empty(b)) return empty(a) === empty(b) ? 0 : empty(a) ? 1 : -1;
    if (Array.isArray(a) && Array.isArray(b)) {
        for (let i = 0; i < Math.min(a.length, b.length); i++) {
            const c = compare(a[i], b[i]);
            if (c !== 0) return c;
        }
        return a.length - b.length;
    }
    if (typeof a === 'number' && typeof b === 'number') return a - b;
    if (typeof a === 'boolean' && typeof b === 'boolean') return Number(a) - Number(b);
    return String(a).localeCompare(String(b), 'en', { numeric: true, sensitivity: 'base' });
}

/**
 * Tri des lignes déjà chargées (la page courante seulement : la pagination et les filtres restent ceux de l'API).
 * Sans clic, l'ordre de l'API est conservé.
 *
 *   const { rows, header } = useSort(items, { name: (p) => p.name, total: (o) => [o.currency, o.total.amount] });
 *   <thead><tr>{header('name', 'Product')}{header('total', 'Total', { num: true })}</tr></thead>
 */
export function useSort(items, accessors) {
    const [sort, setSort] = useState(null); // { key, dir: 'asc' | 'desc' }

    let rows = items;
    if (sort && Array.isArray(items) && accessors[sort.key]) {
        const get = accessors[sort.key];
        const factor = sort.dir === 'asc' ? 1 : -1;
        rows = items
            .map((item, index) => ({ item, index }))
            .sort((x, y) => compare(get(x.item), get(y.item)) * factor || x.index - y.index)
            .map((x) => x.item);
    }

    function toggle(key) {
        setSort((s) => {
            if (!s || s.key !== key) return { key, dir: 'asc' };
            if (s.dir === 'asc') return { key, dir: 'desc' };
            return null; // troisième clic : retour à l'ordre de l'API
        });
    }

    function header(key, label, { num = false } = {}) {
        const active = sort?.key === key;
        const ariaSort = active ? (sort.dir === 'asc' ? 'ascending' : 'descending') : 'none';
        return (
            <th key={key} scope="col" className={num ? 'num' : undefined} aria-sort={ariaSort}>
                <button type="button" className={`sort-button${active ? ' is-active' : ''}`} onClick={() => toggle(key)}>
                    {label}
                    <span className="sort-icon" aria-hidden="true">{active ? (sort.dir === 'asc' ? '↑' : '↓') : '↕'}</span>
                </button>
            </th>
        );
    }

    return { rows, header };
}
