import { useEffect, useRef, useState } from 'react';
import { Link, NavLink, useLocation, useNavigate } from 'react-router';
import { useAuth } from '../auth/AuthContext.jsx';
import { boot } from '../boot.js';
import { useCached } from '../hooks/useCached.js';
import { useShop } from '../shop/ShopContext.jsx';
import CurrencySelect from './CurrencySelect.jsx';
import Icon from './ui/Icon.jsx';
import { Drawer } from './ui/Overlays.jsx';

const GENDERS = [['women', 'Women'], ['men', 'Men'], ['kids', 'Kids']];

/** Collection en vente la plus récente (date de lancement passée). */
export function latestCollection(collections) {
    const today = new Date().toISOString().slice(0, 10);
    return (collections || []).filter((c) => c.launch_date <= today).sort((a, b) => b.launch_date.localeCompare(a.launch_date))[0] ?? null;
}

/**
 * En-tête : bandeau livraison offerte, mot-symbole ULTRA, navigation par collection, genre et famille,
 * devise, compte, panier (tiroir). En dessous de 900 px : menu dans un tiroir à gauche.
 */
export default function Header() {
    const { user, logout } = useAuth();
    const { cartCount, openCart, freeShippingFrom } = useShop();
    const filters = useCached('/catalog/filters');
    const navigate = useNavigate();
    const location = useLocation();
    const [leaving, setLeaving] = useState(false);
    const [menuOpen, setMenuOpen] = useState(false);

    // Navigation : le menu mobile se ferme
    useEffect(() => setMenuOpen(false), [location.pathname, location.search]);

    // Accueil d'abord : une page protégée ne doit pas renvoyer vers /login pendant la déconnexion
    async function handleLogout() {
        setLeaving(true);
        setMenuOpen(false);
        navigate('/');
        await logout();
        setLeaving(false);
    }

    const families = filters?.categories ?? [];
    const collections = filters?.collections ?? [];
    const current = latestCollection(collections);

    return (
        <header className="site-header">
            <a className="skip-link" href="#main">Skip to content</a>
            <p className="announcement">
                <Icon name="truck" size={16} />
                <span>
                    {freeShippingFrom ? <>Free delivery from <strong className="tabular">{freeShippingFrom.formatted}</strong></> : 'Delivery to 5 countries'}
                    <span className="announcement-extra"> · Returns within 30 days</span>
                </span>
            </p>

            <div className="container header-bar">
                <div className="header-start">
                    <button type="button" className="icon-button header-menu-button" onClick={() => setMenuOpen(true)} aria-expanded={menuOpen} aria-label="Menu">
                        <Icon name="menu" />
                    </button>
                    <CurrencySelect />
                </div>

                <Link className="wordmark" to="/" aria-label={`${boot.appName}, home`}>ULTRA</Link>

                <div className="header-end">
                    {user ? (
                        <>
                            {user.role === 'admin' && <NavLink className="header-link header-link-desktop" to="/admin">Admin</NavLink>}
                            <NavLink className="header-link header-account" to="/account">
                                <Icon name="user" /><span className="header-link-text"><span className="nav-hello">Hi, {user.first_name}</span><span className="visually-hidden"> (your account)</span></span>
                            </NavLink>
                            <button type="button" className="link-button header-link header-link-desktop header-logout" onClick={handleLogout} disabled={leaving}>
                                Logout
                            </button>
                        </>
                    ) : (
                        <NavLink className="header-link header-account" to="/login">
                            <Icon name="user" /><span className="header-link-text">Sign in</span>
                        </NavLink>
                    )}
                    {/* Nom accessible = texte visible (« Cart » + pastille) complété d'un texte masqué : « Cart 2 items » */}
                    <button type="button" className="header-link header-cart" onClick={openCart} aria-haspopup="dialog">
                        <Icon name="bag" />
                        <span className="header-link-text">Cart</span>{' '}
                        {cartCount > 0 && <span className="cart-badge">{cartCount}</span>}
                        <span className="visually-hidden">{cartCount > 0 ? ` ${cartCount === 1 ? 'item' : 'items'}` : ' (empty)'}</span>
                    </button>
                </div>
            </div>

            <nav className="header-nav" aria-label="Main">
                <ul className="container header-nav-list">
                    <li><NavLink className="nav-link" to="/shop" end>Shop all</NavLink></li>
                    {current && <li><Link className="nav-link nav-link-accent" to={`/shop?collection=${current.id}`}>New in {current.code}</Link></li>}
                    {GENDERS.map(([value, label]) => (
                        <li key={value}><Link className="nav-link" to={`/shop?gender=${value}`}>{label}</Link></li>
                    ))}
                    <li className="nav-sep" aria-hidden="true" />
                    {families.map((f) => (
                        <li key={f.slug}><Link className="nav-link" to={`/shop?category=${f.slug}`}>{f.name}</Link></li>
                    ))}
                    {collections.length > 0 && <li><CollectionsMenu collections={collections} /></li>}
                </ul>
            </nav>

            <Drawer open={menuOpen} onClose={() => setMenuOpen(false)} title="Menu" side="left" className="menu-drawer">
                <nav aria-label="Mobile">
                    <ul className="menu-list">
                        <li><Link to="/shop">Shop all</Link></li>
                        {current && <li><Link to={`/shop?collection=${current.id}`}>New in — {current.name}</Link></li>}
                        {GENDERS.map(([value, label]) => <li key={value}><Link to={`/shop?gender=${value}`}>{label}</Link></li>)}
                    </ul>
                    <p className="menu-heading">Categories</p>
                    <ul className="menu-list menu-list-small">
                        {families.map((f) => <li key={f.slug}><Link to={`/shop?category=${f.slug}`}>{f.name}</Link></li>)}
                    </ul>
                    <p className="menu-heading">Collections</p>
                    <ul className="menu-list menu-list-small">
                        {collections.map((c) => <li key={c.id}><Link to={`/shop?collection=${c.id}`}>{c.name}</Link></li>)}
                    </ul>
                    <p className="menu-heading">Account</p>
                    <ul className="menu-list menu-list-small">
                        {user ? (
                            <>
                                <li><Link to="/account">My account</Link></li>
                                <li><Link to="/account/orders">Orders</Link></li>
                                <li><Link to="/account/returns">Returns</Link></li>
                                {user.role === 'admin' && <li><Link to="/admin">Admin</Link></li>}
                                <li><button type="button" className="link-button" onClick={handleLogout} disabled={leaving}>Log out</button></li>
                            </>
                        ) : (
                            <>
                                <li><Link to="/login">Sign in</Link></li>
                                <li><Link to="/register">Create an account</Link></li>
                            </>
                        )}
                    </ul>
                </nav>
                <div className="menu-currency"><CurrencySelect variant="full" id="currency-select-menu" /></div>
            </Drawer>
        </header>
    );
}

/** Liste déroulante des collections (bouton + panneau ; Échap ou clic extérieur ferme). */
function CollectionsMenu({ collections }) {
    const [open, setOpen] = useState(false);
    const ref = useRef(null);
    const location = useLocation();

    useEffect(() => setOpen(false), [location.pathname, location.search]);
    useEffect(() => {
        if (!open) return undefined;
        const onDown = (e) => !ref.current?.contains(e.target) && setOpen(false);
        const onKey = (e) => {
            if (e.key === 'Escape') {
                setOpen(false);
                ref.current?.querySelector('button')?.focus();
            }
        };
        document.addEventListener('mousedown', onDown);
        document.addEventListener('keydown', onKey);
        return () => {
            document.removeEventListener('mousedown', onDown);
            document.removeEventListener('keydown', onKey);
        };
    }, [open]);

    return (
        <div className="nav-menu" ref={ref} onBlur={(e) => !ref.current?.contains(e.relatedTarget) && setOpen(false)}>
            <button type="button" className="nav-link nav-menu-button" aria-expanded={open} aria-controls="collections-menu" onClick={() => setOpen((o) => !o)}>
                Collections <Icon name="chevron" size={14} />
            </button>
            {open && (
                <ul className="nav-menu-panel" id="collections-menu">
                    {collections.map((c) => (
                        <li key={c.id}>
                            <Link to={`/shop?collection=${c.id}`}>
                                <span className="nav-menu-code">{c.code}</span>
                                <span>{c.name}</span>
                            </Link>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
