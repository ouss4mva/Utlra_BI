import { Route, Routes } from 'react-router';
import { RequireAuth, RequireGuest } from './components/guards.jsx';
import Layout from './components/Layout.jsx';
import AccountPage from './pages/AccountPage.jsx';
import CartPage from './pages/CartPage.jsx';
import CheckoutPage from './pages/CheckoutPage.jsx';
import HomePage from './pages/HomePage.jsx';
import LoginPage from './pages/LoginPage.jsx';
import NotFoundPage from './pages/NotFoundPage.jsx';
import OrderConfirmationPage from './pages/OrderConfirmationPage.jsx';
import ProductPage from './pages/ProductPage.jsx';
import RegisterPage from './pages/RegisterPage.jsx';
import ShopPage from './pages/ShopPage.jsx';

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
                    <Route path="account" element={<AccountPage />} />
                    <Route path="checkout" element={<CheckoutPage />} />
                    <Route path="orders/:id/confirmation" element={<OrderConfirmationPage />} />
                </Route>

                <Route path="*" element={<NotFoundPage />} />
            </Route>
        </Routes>
    );
}
