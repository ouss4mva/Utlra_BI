import { NavLink, Outlet } from 'react-router';
import { useAuth } from '../../auth/AuthContext.jsx';

const LINKS = [
    ['/account', 'Overview', true],
    ['/account/profile', 'Profile'],
    ['/account/orders', 'Orders'],
    ['/account/returns', 'Returns'],
    ['/account/password', 'Password'],
];

/** Mise en page de l'espace client : menu latéral (onglets défilants sur mobile) et page courante. */
export default function AccountLayout() {
    const { user } = useAuth();
    return (
        <div className="account-layout">
            <aside className="account-aside">
                <p className="eyebrow">My account</p>
                {user && (
                    <p className="account-who">
                        <span className="account-name">{user.first_name} {user.last_name}</span>
                        <span className="account-email muted">{user.email}</span>
                    </p>
                )}
                <nav className="account-nav" aria-label="My account">
                    <ul>
                        {LINKS.map(([to, label, end]) => (
                            <li key={to}><NavLink to={to} end={end}>{label}</NavLink></li>
                        ))}
                    </ul>
                </nav>
            </aside>
            <div className="account-main"><Outlet /></div>
        </div>
    );
}
