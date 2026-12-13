import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { BrowserRouter } from 'react-router';
import App from './App.jsx';
import { AuthProvider } from './auth/AuthContext.jsx';
import { boot } from './boot.js';
import { ShopProvider } from './shop/ShopContext.jsx';
import './styles/app.css';

createRoot(document.getElementById('root')).render(
    <StrictMode>
        {/* basename : sous-dossier éventuel (XAMPP), fourni par PHP */}
        <BrowserRouter basename={boot.basePath || '/'}>
            <AuthProvider>
                <ShopProvider>
                    <App />
                </ShopProvider>
            </AuthProvider>
        </BrowserRouter>
    </StrictMode>,
);
