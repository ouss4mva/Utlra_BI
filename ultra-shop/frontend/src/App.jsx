import { Route, Routes } from 'react-router';
import { RequireAuth, RequireGuest } from './components/guards.jsx';
import Layout from './components/Layout.jsx';
import AccountPage from './pages/AccountPage.jsx';
import HomePage from './pages/HomePage.jsx';
import LoginPage from './pages/LoginPage.jsx';
import NotFoundPage from './pages/NotFoundPage.jsx';
import RegisterPage from './pages/RegisterPage.jsx';

/** Pages de l'application. Toute URL hors /api est servie par PHP avec la même coquille. */
export default function App() {
    return (
        <Routes>
            <Route element={<Layout />}>
                <Route index element={<HomePage />} />

                {/* Visiteurs uniquement */}
                <Route element={<RequireGuest />}>
                    <Route path="login" element={<LoginPage />} />
                    <Route path="register" element={<RegisterPage />} />
                </Route>

                {/* Clients connectés */}
                <Route element={<RequireAuth />}>
                    <Route path="account" element={<AccountPage />} />
                </Route>

                <Route path="*" element={<NotFoundPage />} />
            </Route>
        </Routes>
    );
}
