import { useEffect, useRef, useState } from 'react';
import { Link, useNavigate, useSearchParams } from 'react-router';
import Pagination from '../components/Pagination.jsx';
import { ProductGrid, ProductGridSkeleton } from '../components/ProductCard.jsx';
import Button from '../components/ui/Button.jsx';
import Icon from '../components/ui/Icon.jsx';
import { CloseButton } from '../components/ui/Overlays.jsx';
import { EmptyState, ErrorState } from '../components/ui/States.jsx';
import { useApi } from '../hooks/useApi.js';
import { useDialog } from '../hooks/useDialog.js';
import { usePageTitle } from '../hooks/usePageTitle.js';
import { useShop } from '../shop/ShopContext.jsx';

const FILTER_KEYS = ['q', 'category', 'collection', 'gender', 'size', 'color', 'min_price', 'max_price', 'sort', 'per_page'];
const GENDER_LABELS = { women: 'Women', men: 'Men', unisex: 'Unisex', kids: 'Kids' };
const SORT_LABELS = { newest: 'Newest', price_asc: 'Price: low to high', price_desc: 'Price: high to low' };

/** Nom d'une catégorie (famille ou sous-catégorie) à partir de son slug. */
function categoryName(tree, slug) {
    for (const family of tree || []) {
        if (family.slug === slug) return family.name;
        const child = family.children.find((c) => c.slug === slug);
        if (child) return child.name;
    }
    return slug;
}

/**
 * Boutique. Les filtres sont un formulaire GET : l'URL les reflète (lien partageable, bouton Retour).
 * Les règles (valeurs autorisées, prix dans la devise affichée, pagination) sont appliquées par l'API.
 * Sous 900 px, le même formulaire s'ouvre en tiroir (bouton Filters).
 */
export default function ShopPage() {
    const [searchParams] = useSearchParams();
    const navigate = useNavigate();
    const { currency } = useShop();
    const [filtersOpen, setFiltersOpen] = useState(false);
    const panelRef = useRef(null);
    useDialog(panelRef, filtersOpen, () => setFiltersOpen(false));

    const query = new URLSearchParams(searchParams);
    query.set('currency', currency);
    const products = useApi(`/products?${query.toString()}`, { keepPrevious: true });
    const filters = useApi('/catalog/filters');

    const value = (key) => searchParams.get(key) ?? '';
    const hasFilters = FILTER_KEYS.some((key) => key !== 'sort' && key !== 'per_page' && searchParams.get(key));
    const f = filters.data;

    // Nouvelle recherche (URL) : le tiroir se ferme
    useEffect(() => setFiltersOpen(false), [searchParams]);
    // Passage en grand écran : plus de tiroir
    useEffect(() => {
        const mq = window.matchMedia('(min-width: 900px)');
        const onChange = () => mq.matches && setFiltersOpen(false);
        mq.addEventListener('change', onChange);
        return () => mq.removeEventListener('change', onChange);
    }, []);

    // Titre selon le filtre principal
    const collection = f?.collections?.find((c) => String(c.id) === value('collection'));
    let title = 'Shop';
    if (value('category')) title = categoryName(f?.categories, value('category'));
    else if (collection) title = collection.name;
    else if (value('gender')) title = GENDER_LABELS[value('gender')] ?? 'Shop';
    else if (value('q')) title = `“${value('q')}”`;
    usePageTitle(title === 'Shop' ? 'Shop' : `${title.replace(/[“”]/g, '')} — Shop`);

    /** Soumission du formulaire : paramètres non vides seulement, retour à la page 1. */
    function handleSubmit(event) {
        event.preventDefault();
        const params = new URLSearchParams();
        for (const [key, val] of new FormData(event.currentTarget)) {
            if (typeof val === 'string' && val.trim() !== '') params.set(key, val.trim());
        }
        const qs = params.toString();
        navigate(qs ? `/shop?${qs}` : '/shop');
    }
    const submitOnChange = (event) => event.currentTarget.form.requestSubmit();

    /** Lien qui retire un filtre (pastilles actives). */
    const without = (...keys) => {
        const params = new URLSearchParams(searchParams);
        keys.forEach((k) => params.delete(k));
        params.delete('page');
        const qs = params.toString();
        return qs ? `/shop?${qs}` : '/shop';
    };
    const active = [
        value('q') && { label: `Search: ${value('q')}`, to: without('q') },
        value('category') && { label: categoryName(f?.categories, value('category')), to: without('category') },
        collection && { label: collection.code, to: without('collection') },
        value('gender') && { label: GENDER_LABELS[value('gender')] ?? value('gender'), to: without('gender') },
        value('size') && { label: `Size ${value('size')}`, to: without('size') },
        value('color') && { label: value('color'), to: without('color') },
        (value('min_price') || value('max_price')) && { label: `${value('min_price') || '0'}–${value('max_price') || '∞'} ${currency}`, to: without('min_price', 'max_price') },
    ].filter(Boolean);

    const meta = products.meta;
    const activeCount = active.length;

    return (
        <section className="shop">
            <header className="shop-head">
                <p className="eyebrow">{title === 'Shop' ? 'All products' : 'Shop'}</p>
                <h1>{title}</h1>
                {collection && <p className="lead">The {collection.name} collection, launched {new Date(`${collection.launch_date}T12:00:00`).toLocaleDateString('en-GB', { month: 'long', year: 'numeric' })}.</p>}
            </header>

            <div className="shop-layout">
                {/* Formulaire de filtres : colonne latérale (900 px et plus) ou tiroir */}
                <div
                    ref={panelRef}
                    className={`filters-panel${filtersOpen ? ' is-open' : ''}`}
                    role={filtersOpen ? 'dialog' : undefined}
                    aria-modal={filtersOpen ? 'true' : undefined}
                    aria-label={filtersOpen ? 'Filters' : undefined}
                    tabIndex={filtersOpen ? -1 : undefined}
                >
                    <div className="filters-panel-head">
                        <h2 className="drawer-title">Filters</h2>
                        <CloseButton onClick={() => setFiltersOpen(false)} label="Close filters" />
                    </div>
                    {/* key : le formulaire reprend les valeurs de l'URL après chaque navigation */}
                    <form id="shop-filters" key={searchParams.toString()} className="filters" method="get" onSubmit={handleSubmit} aria-label="Filters">
                        <fieldset className="filter-group">
                            <legend className="filter-legend">Category</legend>
                            <label className="radio"><input type="radio" name="category" value="" defaultChecked={!value('category')} onChange={submitOnChange} /> All</label>
                            {(f?.categories || []).map((family) => (
                                <div key={family.slug} className="filter-family">
                                    <label className="radio radio-family"><input type="radio" name="category" value={family.slug} defaultChecked={value('category') === family.slug} onChange={submitOnChange} /> {family.name}</label>
                                    {family.children.map((child) => (
                                        <label key={child.slug} className="radio radio-child">
                                            <input type="radio" name="category" value={child.slug} defaultChecked={value('category') === child.slug} onChange={submitOnChange} /> {child.name}
                                        </label>
                                    ))}
                                </div>
                            ))}
                        </fieldset>

                        <div className="filter-group">
                            <label className="filter-field" htmlFor="filter-collection">Collection</label>
                            <select id="filter-collection" className="input select" name="collection" defaultValue={value('collection')} onChange={submitOnChange}>
                                <option value="">All collections</option>
                                {(f?.collections || []).map((c) => <option key={c.id} value={String(c.id)}>{c.name}</option>)}
                            </select>
                        </div>
                        <div className="filter-group">
                            <label className="filter-field" htmlFor="filter-gender">Gender</label>
                            <select id="filter-gender" className="input select" name="gender" defaultValue={value('gender')} onChange={submitOnChange}>
                                <option value="">All</option>
                                {(f?.genders || []).map((g) => <option key={g} value={g}>{GENDER_LABELS[g] || g}</option>)}
                            </select>
                        </div>
                        <div className="filter-group filter-stack">
                            <div>
                                <label className="filter-field" htmlFor="filter-size">Size</label>
                                <select id="filter-size" className="input select" name="size" defaultValue={value('size')} onChange={submitOnChange}>
                                    <option value="">All sizes</option>
                                    {(f?.sizes || []).map((s) => <option key={s} value={s}>{s}</option>)}
                                </select>
                            </div>
                            <div>
                                <label className="filter-field" htmlFor="filter-color">Colour</label>
                                <select id="filter-color" className="input select" name="color" defaultValue={value('color')} onChange={submitOnChange}>
                                    <option value="">All colours</option>
                                    {(f?.colors || []).map((c) => <option key={c} value={c}>{c}</option>)}
                                </select>
                            </div>
                        </div>

                        <fieldset className="filter-group filter-price">
                            <legend className="filter-legend">Price ({currency})</legend>
                            <div className="filter-pair">
                                <label className="filter-small">Min <input className="input" type="number" name="min_price" min="0" step="0.01" inputMode="decimal" defaultValue={value('min_price')} /></label>
                                <label className="filter-small">Max <input className="input" type="number" name="max_price" min="0" step="0.01" inputMode="decimal" defaultValue={value('max_price')} /></label>
                            </div>
                        </fieldset>

                        <div className="filter-actions">
                            <Button type="submit" variant="dark" block>Apply filters</Button>
                            {hasFilters && <Link to="/shop" className="link-reset">Reset all filters</Link>}
                        </div>
                    </form>
                </div>

                <div className="shop-results">
                    <div className="shop-toolbar">
                        <div className="shop-search">
                            <label htmlFor="shop-q" className="visually-hidden">Search products</label>
                            <input id="shop-q" className="input" form="shop-filters" key={`q-${value('q')}`} type="search" name="q" placeholder="Search products" defaultValue={value('q')} maxLength={100} />
                        </div>
                        <button type="button" className="button button-secondary shop-filters-button" onClick={() => setFiltersOpen(true)} aria-expanded={filtersOpen}>
                            <Icon name="filter" /> Filters{activeCount > 0 && <span className="filters-count">{activeCount}</span>}
                        </button>
                        <div className="sort">
                            <label htmlFor="shop-sort">Sort</label>
                            <select id="shop-sort" className="input select" form="shop-filters" key={`sort-${value('sort')}`} name="sort" defaultValue={value('sort') || 'newest'} onChange={submitOnChange}>
                                {Object.entries(SORT_LABELS).map(([key, label]) => <option key={key} value={key}>{label}</option>)}
                            </select>
                        </div>
                        {value('per_page') && <input form="shop-filters" type="hidden" name="per_page" value={value('per_page')} />}
                    </div>

                    <div className="shop-status">
                        <p className="shop-count" aria-live="polite">
                            {meta ? <><strong className="tabular">{meta.total}</strong> {meta.total === 1 ? 'product' : 'products'}</> : ' '}
                        </p>
                        {active.length > 0 && (
                            <ul className="active-filters" aria-label="Active filters">
                                {active.map((a) => (
                                    <li key={a.label}><Link to={a.to} className="filter-pill" aria-label={`Remove filter ${a.label}`}>{a.label} <span aria-hidden="true">×</span></Link></li>
                                ))}
                            </ul>
                        )}
                    </div>

                    {products.loading && !products.data && <ProductGridSkeleton count={8} />}
                    {products.error && <ErrorState title="Products could not be loaded" message={products.error.message} />}
                    {products.data && products.data.length === 0 && (
                        <EmptyState title="No products found." action={<Link className="button button-secondary" to="/shop">Reset filters</Link>}>
                            <p>Try another size, colour or price range.</p>
                        </EmptyState>
                    )}
                    {products.data && products.data.length > 0 && (
                        <div aria-busy={products.loading || undefined} className={products.loading ? 'is-refreshing' : undefined}>
                            <ProductGrid products={products.data} priorityCount={4} className="shop-grid" />
                        </div>
                    )}
                    <Pagination meta={meta} searchParams={searchParams} />
                </div>
            </div>
            {filtersOpen && <div className="overlay filters-overlay" onClick={() => setFiltersOpen(false)} aria-hidden="true" />}
        </section>
    );
}
