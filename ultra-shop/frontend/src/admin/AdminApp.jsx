import { NavLink, Outlet, Route, Routes } from 'react-router';
import NotFoundPage from '../pages/NotFoundPage.jsx';
import CollectionsPage from './CollectionsPage.jsx';
import CouponsPage from './CouponsPage.jsx';
import DashboardPage from './DashboardPage.jsx';
import OrderPage from './OrderPage.jsx';
import OrdersPage from './OrdersPage.jsx';
import ProductEditPage from './ProductEditPage.jsx';
import ProductsPage from './ProductsPage.jsx';
import ReturnsPage from './ReturnsPage.jsx';

/*
 * Espace administrateur (chargé à la demande). Les règles sont toutes côté PHP :
 * l'interface n'affiche que les actions que l'API déclare permises (allowed_actions, allowed_transitions).
 */
const LINKS = [
    ['/admin', 'Dashboard', true],
    ['/admin/products', 'Products'],
    ['/admin/orders', 'Orders'],
    ['/admin/returns', 'Returns'],
    ['/admin/coupons', 'Coupons'],
    ['/admin/collections', 'Collections'],
];

export default function AdminApp() {
    return (
        <Routes>
            <Route element={<AdminLayout />}>
                <Route index element={<DashboardPage />} />
                <Route path="products" element={<ProductsPage />} />
                <Route path="products/new" element={<ProductEditPage />} />
                <Route path="products/:id" element={<ProductEditPage />} />
                <Route path="orders" element={<OrdersPage />} />
                <Route path="orders/:id" element={<OrderPage />} />
                <Route path="returns" element={<ReturnsPage />} />
                <Route path="coupons" element={<CouponsPage />} />
                <Route path="collections" element={<CollectionsPage />} />
                <Route path="*" element={<NotFoundPage />} />
            </Route>
        </Routes>
    );
}

/** Menu latéral et page courante. */
function AdminLayout() {
    return (
        <div className="account-layout admin-layout">
            <nav className="account-nav" aria-label="Administration">
                <p className="eyebrow">Administration</p>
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
