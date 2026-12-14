import { createContext, useCallback, useContext, useMemo, useRef, useState } from 'react';
import { createPortal } from 'react-dom';

/*
 * Messages éphémères en bas de l'écran (ajout au panier, devise changée…), annoncés par aria-live.
 * Les messages importants (erreurs de formulaire) restent dans la page (Alert) : un toast ne les remplace pas.
 */
const ToastContext = createContext({ toast: () => {} });
const DURATION = 4500;

export function ToastProvider({ children }) {
    const [items, setItems] = useState([]);
    const seq = useRef(0);

    const dismiss = useCallback((id) => setItems((list) => list.filter((t) => t.id !== id)), []);
    const toast = useCallback((text, { type = 'info', action = null } = {}) => {
        const id = ++seq.current;
        setItems((list) => [...list.slice(-2), { id, text, type, action }]);
        window.setTimeout(() => dismiss(id), DURATION);
    }, [dismiss]);

    const value = useMemo(() => ({ toast }), [toast]);
    return (
        <ToastContext.Provider value={value}>
            {children}
            {createPortal(
                <div className="toasts" aria-live="polite" aria-relevant="additions">
                    {items.map((t) => (
                        <div key={t.id} className={`toast toast-${t.type}`}>
                            <span>{t.text}</span>
                            {t.action}
                            <button type="button" className="toast-close" onClick={() => dismiss(t.id)} aria-label="Dismiss">×</button>
                        </div>
                    ))}
                </div>,
                document.body,
            )}
        </ToastContext.Provider>
    );
}

export function useToast() {
    return useContext(ToastContext).toast;
}
