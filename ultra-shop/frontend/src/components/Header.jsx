import { useState } from 'react';
import { Link, NavLink, useNavigate } from 'react-router';
import { useAuth } from '../auth/AuthContext.jsx';
import { asset, boot } from '../boot.js';
import { useShop } from '../shop/ShopContext.jsx';
import CurrencySelect from './CurrencySelect.jsx';

export default function Header() {
    const { user, logout } = useAuth();
    const { cartCount } = useShop();
    const navigate = useNavigate();
    const [leaving, setLeaving] = useState(false);

    // Accueil d'abord : une page protégée ne doit pas renvoyer vers /login pendant la déconnexion
    async function handleLogout() {
        setLeaving(true);
        navigate('/');
        await logout();
        setLeaving(false);
    }

    return (
        <header className="site-header">
            <nav className="container nav" aria-label="Main">
                <Link className="logo" to="/" aria-label={`${boot.appName} home`}>
                    <img src={asset('img/logo.svg')} alt="" width="28" height="28" />
                    <span>ULTRA</span>
                </Link>
                <ul className="nav-links">
                    <li><NavLink className="nav-link" to="/" end>Home</NavLink></li>
                    <li><NavLink className="nav-link" to="/shop">Shop</NavLink></li>
                </ul>
                <ul className="nav-links nav-user">
                    <li><CurrencySelect /></li>
                    <li>
                        <NavLink className="nav-link nav-cart" to="/cart" aria-label={`Cart, ${cartCount} ${cartCount === 1 ? 'item' : 'items'}`}>
                            Cart{cartCount > 0 && <span className="cart-badge" aria-hidden="true">{cartCount}</span>}
                        </NavLink>
                    </li>
                    {user ? (
                        <>
                            <li className="nav-hello">Hi, {user.first_name}</li>
                            {user.role === 'admin' && <li><NavLink className="nav-link" to="/admin">Admin</NavLink></li>}
                            <li><NavLink className="nav-link" to="/account">Account</NavLink></li>
                            <li>
                                <button type="button" className="link-button" onClick={handleLogout} disabled={leaving}>
                                    Logout
                                </button>
                            </li>
                        </>
                    ) : (
                        <>
                            <li><NavLink className="nav-link" to="/login">Login</NavLink></li>
                            <li><Link className="button button-small" to="/register">Register</Link></li>
                        </>
                    )}
                </ul>
            </nav>
        </header>
    );
}
