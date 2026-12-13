import { useEffect, useRef, useState } from 'react';

/*
 * Boutons PayPal (SDK JavaScript officiel, bac à sable). "card" affiche le bouton "Debit or Credit Card" :
 * la carte (Visa, Mastercard) est saisie dans le formulaire de PayPal, jamais sur notre page.
 * La commande PayPal est créée par PHP ; ici on ne fait que l'afficher puis signaler l'accord ou l'abandon.
 */
let loaded = { key: null, promise: null };

function loadSdk(clientId, currency) {
    const key = `${clientId}|${currency}`;
    if (loaded.key === key) {
        return loaded.promise;
    }
    document.getElementById('paypal-sdk')?.remove();
    delete window.paypal;
    const params = new URLSearchParams({
        'client-id': clientId, currency, intent: 'capture', 'enable-funding': 'card', 'disable-funding': 'paylater,venmo',
    });
    loaded = {
        key,
        promise: new Promise((resolve, reject) => {
            const script = document.createElement('script');
            script.id = 'paypal-sdk';
            script.src = `https://www.paypal.com/sdk/js?${params}`;
            script.onload = () => resolve(window.paypal);
            script.onerror = () => {
                loaded = { key: null, promise: null };
                reject(new Error('PayPal could not be loaded.'));
            };
            document.head.appendChild(script);
        }),
    };
    return loaded.promise;
}

export default function PayPalButtons({ clientId, paypal, onApprove, onCancel }) {
    const container = useRef(null);
    const [error, setError] = useState(null);
    const done = useRef(false);

    useEffect(() => {
        let buttons = null;
        let active = true;
        loadSdk(clientId, paypal.currency)
            .then((sdk) => {
                if (!active || !container.current) {
                    return;
                }
                const once = (fn) => () => {
                    if (done.current) return undefined;
                    done.current = true;
                    return fn();
                };
                buttons = sdk.Buttons({
                    fundingSource: paypal.funding === 'card' ? sdk.FUNDING.CARD : sdk.FUNDING.PAYPAL,
                    createOrder: () => paypal.order_id,
                    onApprove: once(onApprove),
                    onCancel: once(onCancel),
                    onError: once(onCancel),
                });
                buttons.render(container.current);
            })
            .catch((e) => {
                setError(e.message);
                if (!done.current) {
                    done.current = true;
                    onCancel();
                }
            });
        return () => {
            active = false;
            buttons?.close?.();
        };
        // le composant est recréé pour chaque commande PayPal
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [clientId, paypal.order_id]);

    return (
        <>
            {error && <p className="field-error">{error}</p>}
            <div ref={container} className="paypal-buttons" />
        </>
    );
}
