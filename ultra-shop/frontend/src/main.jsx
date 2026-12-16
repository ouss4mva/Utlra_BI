import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { BrowserRouter } from 'react-router';
import App from './App.jsx';
import { AuthProvider } from './auth/AuthContext.jsx';
import { boot } from './boot.js';
import { ToastProvider } from './components/ui/Toast.jsx';
import { ShopProvider } from './shop/ShopContext.jsx';
import './styles/index.css';

createRoot(document.getElementById('root')).render(
    <StrictMode>
        {/* basename : sous-dossier éventuel (XAMPP), fourni par PHP */}
        <BrowserRouter basename={boot.basePath || '/'}>
            <AuthProvider>
                <ShopProvider>
                    <ToastProvider>
                        <App />
                    </ToastProvider>
                </ShopProvider>
            </AuthProvider>
        </BrowserRouter>
    </StrictMode>,
);
