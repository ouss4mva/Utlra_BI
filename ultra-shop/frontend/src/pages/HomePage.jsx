import { Link } from 'react-router';
import { ProductGrid } from '../components/ProductCard.jsx';
import { useApi } from '../hooks/useApi.js';
import { usePageTitle } from '../hooks/usePageTitle.js';
import { useShop } from '../shop/ShopContext.jsx';

/** "2026-10-02" -> "2 October 2026" */
function longDate(iso) {
    return new Date(`${iso}T12:00:00`).toLocaleDateString('en-GB', { day: 'numeric', month: 'long', year: 'numeric' });
}

/** Accueil : collection courante et 8 de ses produits en stock (GET /api/v1/catalog/home). */
export default function HomePage() {
    usePageTitle('Clothing without borders');
    const { currency } = useShop();
    const home = useApi(`/catalog/home?currency=${currency}`);
    const countries = useApi('/countries');

    const collection = home.data?.collection;

    return (
        <>
            {/* Pendant le chargement : bandeau vide, pour ne pas afficher le mauvais titre une fraction de seconde */}
            {home.loading && !home.data ? (
                <section className="hero" aria-busy="true"><h1>&nbsp;</h1></section>
            ) : collection ? (
                <section className="hero hero-collection">
                    <p className="eyebrow">New collection · launched {longDate(collection.launch_date)}</p>
                    <h1>{collection.name}</h1>
                    {collection.description && <p className="lead">{collection.description}</p>}
                    <p><Link className="button" to={`/shop?collection=${collection.id}`}>Shop the collection</Link></p>
                </section>
            ) : (
                <section className="hero">
                    <p className="eyebrow">Ultra</p>
                    <h1>Clothing without borders.</h1>
                    <p className="lead">Essentials for women, men and kids, shipped across five countries in your own currency.</p>
                    <p><Link className="button" to="/shop">Shop now</Link></p>
                </section>
            )}

            <section className="home-products">
                <div className="section-head">
                    <h2>{home.data && !home.data.fallback && collection ? `New in ${collection.code}` : 'New arrivals'}</h2>
                    <Link to="/shop">View all</Link>
                </div>
                {home.loading && <p className="muted">Loading…</p>}
                {home.error && <p className="muted">Products are unavailable right now.</p>}
                {home.data?.products.length === 0 && <p className="muted">No products in stock yet.</p>}
                {home.data?.products.length > 0 && <ProductGrid products={home.data.products} />}
            </section>

            <section className="panel">
                <h2>We deliver to</h2>
                {countries.error && <p className="muted">Countries are unavailable right now.</p>}
                {countries.data?.length > 0 && (
                    <ul className="country-list">
                        {countries.data.map((country) => (
                            <li key={country.iso_code}>
                                <span className="iso">{country.iso_code}</span>
                                <span className="country-name">{country.name}</span>
                                <span className="currency">{country.currency_code}</span>
                            </li>
                        ))}
                    </ul>
                )}
            </section>
        </>
    );
}
