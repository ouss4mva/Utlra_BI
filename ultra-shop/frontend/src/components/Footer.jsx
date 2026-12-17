import { Link } from 'react-router';
import { useAuth } from '../auth/AuthContext.jsx';
import { boot } from '../boot.js';
import { useCached } from '../hooks/useCached.js';
import { useShop } from '../shop/ShopContext.jsx';

/** Pied de page : liens utiles, pays livrés, livraison offerte selon la devise, mention du projet. */
export default function Footer() {
    const { user } = useAuth();
    const { currency } = useShop();
    const filters = useCached('/catalog/filters');
    const countries = useCached('/countries');
    const thresholds = Object.values(boot.freeShippingFrom);

    return (
        <footer className="site-footer">
            <div className="container footer-grid">
                <div className="footer-brand">
                    <p className="footer-wordmark" aria-hidden="true">ULTRA</p>
                    <p className="footer-tagline">Clothing without borders. Designed in Europe, shipped to six countries in your own currency.</p>
                </div>

                <nav className="footer-col" aria-label="Shop">
                    <h2 className="footer-title">Shop</h2>
                    <ul>
                        <li><Link to="/shop">Shop all</Link></li>
                        {(filters?.categories ?? []).map((f) => <li key={f.slug}><Link to={`/shop?category=${f.slug}`}>{f.name}</Link></li>)}
                    </ul>
                </nav>

                <nav className="footer-col" aria-label="Account">
                    <h2 className="footer-title">Account</h2>
                    <ul>
                        {user ? (
                            <>
                                <li><Link to="/account">My account</Link></li>
                                <li><Link to="/account/orders">Orders</Link></li>
                                <li><Link to="/account/returns">Returns</Link></li>
                            </>
                        ) : (
                            <>
                                <li><Link to="/login">Sign in</Link></li>
                                <li><Link to="/register">Create an account</Link></li>
                            </>
                        )}
                        <li><Link to="/cart">Cart</Link></li>
                    </ul>
                </nav>

                <section className="footer-col" aria-labelledby="footer-delivery">
                    <h2 className="footer-title" id="footer-delivery">Delivery</h2>
                    {thresholds.length > 0 && (
                        <ul className="footer-thresholds">
                            {thresholds.map((m) => (
                                <li key={m.currency} className={m.currency === currency ? 'is-current' : ''}>
                                    Free from <span className="tabular">{m.formatted}</span>
                                    {m.currency === currency && <span className="visually-hidden"> (your currency)</span>}
                                </li>
                            ))}
                        </ul>
                    )}
                    {countries?.length > 0 && (
                        <ul className="footer-countries country-list" aria-label="Countries we deliver to">
                            {countries.map((c) => <li key={c.id}>{c.name}</li>)}
                        </ul>
                    )}
                    <p className="footer-note">Returns accepted within 30 days of delivery.</p>
                </section>
            </div>
            <div className="container footer-legal">
                <p>&copy; {new Date().getFullYear()} {boot.appName}. Fictional brand — university Business Intelligence project.</p>
                <p>Prices in EUR, GBP, USD and MAD.</p>
            </div>
        </footer>
    );
}
