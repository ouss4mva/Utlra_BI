import { useEffect, useMemo, useState } from 'react';
import { Link } from 'react-router';
import { apiWithMeta } from '../api/client.js';
import { ProductGrid, ProductGridSkeleton } from '../components/ProductCard.jsx';
import { ButtonLink } from '../components/ui/Button.jsx';
import Icon from '../components/ui/Icon.jsx';
import PriceTag from '../components/ui/PriceTag.jsx';
import { EmptyState, ErrorState, Skeleton } from '../components/ui/States.jsx';
import { useApi } from '../hooks/useApi.js';
import { useCached } from '../hooks/useCached.js';
import { usePageTitle } from '../hooks/usePageTitle.js';
import { useShop } from '../shop/ShopContext.jsx';
import { toneFor, inkOn } from '../utils/colors.js';

/** "2026-10-02" -> "2 October 2026" */
function longDate(iso) {
    return new Date(`${iso}T12:00:00`).toLocaleDateString('en-GB', { day: 'numeric', month: 'long', year: 'numeric' });
}
/** "2026-10-02" -> "Oct 2026" */
function shortDate(iso) {
    return new Date(`${iso}T12:00:00`).toLocaleDateString('en-GB', { month: 'short', year: 'numeric' });
}

const SEASONS = { SS: 'Spring-Summer', AW: 'Autumn-Winter' };

/**
 * Accueil : collection courante en grand, familles, sélection de la collection (GET /api/v1/catalog/home),
 * bloc éditorial, comparaison des collections (une requête de liste par collection).
 */
export default function HomePage() {
    usePageTitle('Clothing without borders');
    const { currency, freeShippingFrom } = useShop();
    const home = useApi(`/catalog/home?currency=${currency}`);
    const filters = useCached('/catalog/filters');

    const collection = home.data?.collection;

    return (
        <div className="home">
            <Hero loading={home.loading && !home.data} collection={collection} />

            <section className="section home-categories" aria-labelledby="home-categories-title">
                <div className="section-head">
                    <h2 id="home-categories-title">Shop by category</h2>
                    <Link to="/shop">Shop all</Link>
                </div>
                <ul className="category-grid">
                    {(filters?.categories ?? Array.from({ length: 5 }, () => null)).map((family, i) => (
                        <li key={family?.slug ?? i}>
                            {family ? <CategoryTile family={family} /> : <Skeleton className="category-tile is-skeleton" height="auto" />}
                        </li>
                    ))}
                </ul>
            </section>

            <section className="section home-products" aria-labelledby="home-products-title">
                <div className="section-head">
                    <h2 id="home-products-title">{home.data && !home.data.fallback && collection ? `New in ${collection.code}` : 'New arrivals'}</h2>
                    <Link to={collection ? `/shop?collection=${collection.id}` : '/shop'}>View all</Link>
                </div>
                {home.loading && <ProductGridSkeleton count={4} />}
                {home.error && <ErrorState title="Products are unavailable right now" message="Please try again in a few minutes." />}
                {home.data?.products.length === 0 && <EmptyState title="No products in stock yet" />}
                {home.data?.products.length > 0 && <ProductGrid products={home.data.products} />}
            </section>

            <section className="section editorial" aria-labelledby="editorial-title">
                <div className="editorial-text">
                    <p className="eyebrow">The Ultra idea</p>
                    <h2 id="editorial-title" className="editorial-title">Clothing <em>without</em> borders.</h2>
                    <p className="lead">
                        Durable essentials cut in honest fabrics — selvedge denim, merino, organic cotton —
                        released twice a year and shipped to six countries, in your own currency.
                    </p>
                </div>
                <ul className="editorial-facts">
                    <li><span className="fact-figure">6</span><span>countries delivered</span></li>
                    <li><span className="fact-figure">4</span><span>currencies: EUR, GBP, USD, MAD</span></li>
                    <li><span className="fact-figure">30</span><span>days to return an item</span></li>
                    <li>
                        <span className="fact-figure fact-figure-small">{freeShippingFrom ? <PriceTag price={freeShippingFrom} /> : 'Free'}</span>
                        <span>free delivery threshold</span>
                    </li>
                </ul>
            </section>

            {filters?.collections?.length > 1 && <CollectionComparison collections={filters.collections} currentId={collection?.id} />}
        </div>
    );
}

/** Grand bandeau de la collection courante (ou de la marque s'il n'y en a pas). */
function Hero({ loading, collection }) {
    if (loading) {
        return (
            <section className="hero" aria-busy="true">
                <div className="hero-text">
                    <Skeleton width="40%" height="0.75rem" />
                    <h1 className="display"><Skeleton width="80%" height="1em" /></h1>
                    <Skeleton width="60%" />
                </div>
                <div className="hero-poster is-skeleton"><Skeleton width="100%" height="100%" /></div>
            </section>
        );
    }
    if (!collection) {
        return (
            <section className="hero">
                <div className="hero-text">
                    <p className="eyebrow">Ultra</p>
                    <h1 className="display">Clothing without borders.</h1>
                    <p className="lead">Essentials for women, men and kids, shipped across six countries in your own currency.</p>
                    <div className="hero-actions"><ButtonLink to="/shop" size="lg">Discover</ButtonLink></div>
                </div>
                <div className="hero-poster" aria-hidden="true"><span className="hero-poster-code">Ultra</span></div>
            </section>
        );
    }
    return (
        <section className="hero hero-collection">
            <div className="hero-text">
                <p className="eyebrow">New collection · launched {longDate(collection.launch_date)}</p>
                <h1 className="display">{collection.name}</h1>
                {collection.description && <p className="lead">{collection.description}</p>}
                <div className="hero-actions">
                    <ButtonLink to={`/shop?collection=${collection.id}`} size="lg">Discover the collection <Icon name="arrow" size={18} /></ButtonLink>
                    <Link className="button button-link" to="/shop">Shop everything</Link>
                </div>
            </div>
            <div className="hero-poster" aria-hidden="true">
                <span className="hero-poster-mark">Ultra</span>
                <span className="hero-poster-code">{collection.code}</span>
                <span className="hero-poster-caption">{SEASONS[collection.code.slice(0, 2)] ?? 'Collection'} · {shortDate(collection.launch_date)}</span>
            </div>
        </section>
    );
}

/** Tuile de famille : teinte stable, nom en grand, sous-catégories. */
function CategoryTile({ family }) {
    const bg = toneFor(family.slug);
    return (
        <Link className="category-tile" to={`/shop?category=${family.slug}`} style={{ '--tile-bg': bg, '--tile-ink': inkOn(bg) }}>
            <span className="category-name">{family.name}</span>
            <span className="category-children">{family.children.map((c) => c.name).join(' · ')}</span>
            <span className="category-cta">Shop <Icon name="arrow" size={16} /></span>
        </Link>
    );
}

/** Comparaison des collections : date de lancement, nombre de pièces, prix d'entrée (API de liste, une requête chacune). */
function CollectionComparison({ collections, currentId }) {
    const { currency } = useShop();
    const [stats, setStats] = useState(null);
    const sorted = useMemo(() => [...collections].sort((a, b) => a.launch_date.localeCompare(b.launch_date)), [collections]);

    useEffect(() => {
        let active = true;
        setStats(null);
        // Prix le plus bas et nombre de pièces : première page triée par prix croissant
        Promise.all(sorted.map((c) => apiWithMeta(`/products?collection=${c.id}&sort=price_asc&per_page=1&currency=${currency}`)
            .then(({ data, meta }) => ({ id: c.id, total: meta?.total ?? 0, from: data?.[0]?.price ?? null }))
            .catch(() => ({ id: c.id, total: null, from: null }))))
            .then((list) => active && setStats(Object.fromEntries(list.map((x) => [x.id, x]))));
        return () => {
            active = false;
        };
    }, [sorted, currency]);

    const max = stats ? Math.max(1, ...Object.values(stats).map((x) => x.total ?? 0)) : 1;
    return (
        <section className="section collections-compare" aria-labelledby="collections-title">
            <div className="section-head">
                <h2 id="collections-title">Collections over time</h2>
                <span className="muted small">Pieces and entry price per collection</span>
            </div>
            <ol className="timeline">
                {sorted.map((c) => {
                    const st = stats?.[c.id];
                    return (
                        <li key={c.id} className={`timeline-item${c.id === currentId ? ' is-current' : ''}`}>
                            <Link to={`/shop?collection=${c.id}`} className="timeline-link">
                                <span className="timeline-code">{c.code}</span>
                                <span className="timeline-name">{c.name}</span>
                                <span className="timeline-date">Launched {shortDate(c.launch_date)}</span>
                                <span className="timeline-bar" aria-hidden="true">
                                    <span style={{ width: st?.total ? `${(st.total / max) * 100}%` : '0%' }} />
                                </span>
                                <span className="timeline-figures">
                                    {!st ? <Skeleton width="6rem" /> : st.total === null ? '—' : <><strong className="tabular">{st.total}</strong> {st.total === 1 ? 'piece' : 'pieces'}</>}
                                    {st?.from && <> · from <PriceTag price={st.from} size="sm" /></>}
                                </span>
                                {c.id === currentId && <span className="badge badge-accent">Current</span>}
                            </Link>
                        </li>
                    );
                })}
            </ol>
        </section>
    );
}
