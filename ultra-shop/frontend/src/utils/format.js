/*
 * Mise en forme commune. L'API renvoie les dates en ISO 8601 UTC ("2026-12-13T10:05:00Z") :
 * le navigateur les affiche dans le fuseau du client.
 */

export const ORDER_STATUS_LABELS = {
    pending: 'Pending', paid: 'Paid', shipped: 'Shipped', delivered: 'Delivered', cancelled: 'Cancelled',
};
export const PAYMENT_STATUS_LABELS = { pending: 'Pending', paid: 'Paid', failed: 'Failed', refunded: 'Refunded' };
export const METHOD_LABELS = { card: 'Card', paypal: 'PayPal', bank_transfer: 'Bank transfer', cash_on_delivery: 'Cash on delivery' };
export const SHIPMENT_STATUS_LABELS = { preparing: 'Preparing', in_transit: 'In transit', delivered: 'Delivered', lost: 'Lost' };
export const RETURN_STATUS_LABELS = { requested: 'Requested', approved: 'Approved', received: 'Received', refunded: 'Refunded', rejected: 'Rejected' };
export const RETURN_REASONS = [
    ['size_too_small', 'Size too small'],
    ['size_too_large', 'Size too large'],
    ['defect', 'Defective item'],
    ['not_as_described', 'Not as described'],
    ['changed_mind', 'Changed my mind'],
    ['other', 'Other'],
];
export const REASON_LABELS = Object.fromEntries(RETURN_REASONS);
export const LOYALTY_LABELS = { standard: 'Standard', silver: 'Silver', gold: 'Gold' };

/** "13 Dec 2026" ; "—" sans date */
export function formatDate(iso) {
    if (!iso) return '—';
    return new Date(iso).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' });
}

/** "13 Dec 2026, 11:05" (heure locale du navigateur) */
export function formatDateTime(iso) {
    if (!iso) return '—';
    return new Date(iso).toLocaleString('en-GB', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });
}

/* Argent : l'API envoie { amount (centimes, entier), currency, formatted }. On ne fait que l'afficher. */
const MONEY_LOCALES = { EUR: 'en-IE', GBP: 'en-GB', USD: 'en-US', MAD: 'en-GB' }; // MAD : "MAD 549.00"
const moneyFormats = new Map();

/** "€79.00", "£55.00", "$70.00" avec Intl.NumberFormat dans la devise du montant ; repli : texte de l'API. */
export function formatMoney(money) {
    if (!money) return '';
    if (!Number.isInteger(money.amount) || !money.currency) return money.formatted ?? '';
    try {
        let format = moneyFormats.get(money.currency);
        if (!format) {
            format = new Intl.NumberFormat(MONEY_LOCALES[money.currency] ?? 'en-GB', { style: 'currency', currency: money.currency });
            moneyFormats.set(money.currency, format);
        }
        // Centimes -> unités pour l'affichage seulement (2 décimales, aucun arrondi de calcul)
        return format.format(money.amount / 100);
    } catch {
        return money.formatted ?? '';
    }
}
