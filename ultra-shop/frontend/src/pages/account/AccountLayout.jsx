import { NavLink, Outlet } from 'react-router';

const LINKS = [
    ['/account', 'Overview', true],
    ['/account/profile', 'Profile'],
    ['/account/orders', 'Orders'],
    ['/account/returns', 'Returns'],
    ['/account/password', 'Password'],
];

/** Mise en page de l'espace client : menu latéral et page courante. */
export default function AccountLayout() {
    return (
        <div className="account-layout">
            <nav className="account-nav" aria-label="My account">
                <p className="eyebrow">My account</p>
                <ul>
                    {LINKS.map(([to, label, end]) => (
                        <li key={to}><NavLink to={to} end={end}>{label}</NavLink></li>
                    ))}
                </ul>
            </nav>
            <div className="account-main"><Outlet /></div>
        </div>
    );
}
