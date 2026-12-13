import { useState } from 'react';
import { useShop } from '../shop/ShopContext.jsx';

/** Sélecteur EUR / GBP / USD de la barre de navigation. */
export default function CurrencySelect() {
    const { currency, currencies, setCurrency } = useShop();
    const [saving, setSaving] = useState(false);

    async function handleChange(event) {
        setSaving(true);
        try {
            await setCurrency(event.target.value);
        } catch {
            // devise refusée : le sélecteur reste sur la devise courante
        } finally {
            setSaving(false);
        }
    }

    if (currencies.length === 0) {
        return null;
    }
    return (
        <label className="currency-select">
            <span className="visually-hidden">Currency</span>
            <select value={currency} onChange={handleChange} disabled={saving} aria-label="Currency">
                {currencies.map((c) => (
                    <option key={c.code} value={c.code}>{c.code}</option>
                ))}
            </select>
        </label>
    );
}
