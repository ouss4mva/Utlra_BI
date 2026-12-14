import { lazy, Suspense } from 'react';
import { Route, Routes } from 'react-router';
import { RequireAdmin, RequireAuth, RequireGuest } from './components/guards.jsx';
import Layout from './components/Layout.jsx';
import AccountLayout from './pages/account/AccountLayout.jsx';
import OrderDetailPage from './pages/account/OrderDetailPage.jsx';
import OrdersPage from './pages/account/OrdersPage.jsx';
import OverviewPage from './pages/account/OverviewPage.jsx';
import PasswordPage from './pages/account/PasswordPage.jsx';
import ProfilePage from './pages/account/ProfilePage.jsx';
import ReturnsPage from './pages/account/ReturnsPage.jsx';
import CartPage from './pages/CartPage.jsx';
import CheckoutPage from './pages/CheckoutPage.jsx';
import HomePage from './pages/HomePage.jsx';
import LoginPage from './pages/LoginPage.jsx';
import NotFoundPage from './pages/NotFoundPage.jsx';
import OrderConfirmationPage from './pages/OrderConfirmationPage.jsx';
import ProductPage from './pages/ProductPage.jsx';
import RegisterPage from './pages/RegisterPage.jsx';
import ShopPage from './pages/ShopPage.jsx';

// Espace admin : fichier JavaScript séparé, chargé seulement quand un admin l'ouvre
const AdminApp = lazy(() => import('./admin/AdminApp.jsx'));

/** Pages de l'application. Toute URL hors /api est servie par PHP avec la même coquille. */
export default function App() {
    return (
        <Routes>
            <Route element={<Layout />}>
                <Route index element={<HomePage />} />
                <Route path="shop" element={<ShopPage />} />
                <Route path="products/:slug" element={<ProductPage />} />
                <Route path="cart" element={<CartPage />} />

                {/* Visiteurs uniquement */}
                <Route element={<RequireGuest />}>
                    <Route path="login" element={<LoginPage />} />
                    <Route path="register" element={<RegisterPage />} />
                </Route>

                {/* Clients connectés */}
                <Route element={<RequireAuth />}>
                    {/* Espace client : menu latéral + page */}
                    <Route path="account" element={<AccountLayout />}>
                        <Route index element={<OverviewPage />} />
                        <Route path="profile" element={<ProfilePage />} />
                        <Route path="password" element={<PasswordPage />} />
                        <Route path="orders" element={<OrdersPage />} />
                        <Route path="orders/:id" element={<OrderDetailPage />} />
                        <Route path="returns" element={<ReturnsPage />} />
                    </Route>
                    <Route path="checkout" element={<CheckoutPage />} />
                    <Route path="orders/:id/confirmation" element={<OrderConfirmationPage />} />
                </Route>

                {/* Administration (PHP refuse déjà /admin aux visiteurs et aux clients) */}
                <Route path="admin/*" element={(
                    <RequireAdmin>
                        <Suspense fallback={<p className="muted">Loading…</p>}><AdminApp /></Suspense>
                    </RequireAdmin>
                )} />

                <Route path="*" element={<NotFoundPage />} />
            </Route>
        </Routes>
    );
}
