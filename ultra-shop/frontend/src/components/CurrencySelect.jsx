import { useState } from 'react';
import { useShop } from '../shop/ShopContext.jsx';
import { useToast } from './ui/Toast.jsx';

const SYMBOLS = { EUR: '€', GBP: '£', USD: '$' };

/**
 * Devise d'affichage (EUR / GBP / USD / MAD). Le pays de livraison, choisi à la commande, fixe la devise payée.
 * variant : compact (en-tête) | full (menu mobile, avec libellé visible).
 */
export default function CurrencySelect({ variant = 'compact', id = 'currency-select' }) {
    const { currency, currencies, setCurrency } = useShop();
    const toast = useToast();
    const [saving, setSaving] = useState(false);

    async function handleChange(event) {
        setSaving(true);
        try {
            const current = await setCurrency(event.target.value);
            toast(`Prices are now shown in ${current}.`);
        } catch {
            toast('The currency could not be changed. Please try again.', { type: 'error' });
        } finally {
            setSaving(false);
        }
    }

    if (currencies.length === 0) {
        return null;
    }
    return (
        <div className={`currency-select currency-select-${variant}`}>
            <label htmlFor={id} className={variant === 'compact' ? 'visually-hidden' : 'currency-label'}>
                Shopping currency
            </label>
            <select id={id} value={currency} onChange={handleChange} disabled={saving}>
                {currencies.map((c) => (
                    <option key={c.code} value={c.code}>{SYMBOLS[c.code] ? `${SYMBOLS[c.code]} ${c.code}` : c.code}{variant === 'full' ? ` — ${c.name}` : ''}</option>
                ))}
            </select>
        </div>
    );
}
