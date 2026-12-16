import { ORDER_STATUS_LABELS, PAYMENT_STATUS_LABELS, RETURN_STATUS_LABELS, SHIPMENT_STATUS_LABELS } from '../../utils/format.js';

/** Étiquette courte. tone : neutral | ink | accent | success | warning | error | info */
export function Badge({ tone = 'neutral', className = '', children }) {
    return <span className={`badge badge-${tone} ${className}`.trim()}>{children}</span>;
}

const LABELS = { order: ORDER_STATUS_LABELS, payment: PAYMENT_STATUS_LABELS, return: RETURN_STATUS_LABELS, shipment: SHIPMENT_STATUS_LABELS };

/** Teinte de chaque statut (commande, paiement, expédition, retour). */
const TONES = {
    pending: 'warning', requested: 'warning', preparing: 'warning',
    paid: 'info', approved: 'info', received: 'info', in_transit: 'info',
    shipped: 'accent',
    delivered: 'success',
    refunded: 'neutral', cancelled: 'neutral',
    failed: 'error', rejected: 'error', lost: 'error',
};

/** Pastille de statut : point de couleur + libellé (la couleur n'est jamais la seule information). */
export function StatusPill({ status, kind = 'order' }) {
    if (!status) return <span className="muted">—</span>;
    return (
        <span className={`status-pill status-pill-${TONES[status] ?? 'neutral'} badge-${kind}-${status}`}>
            <span className="status-dot" aria-hidden="true" />
            {LABELS[kind]?.[status] ?? status}
        </span>
    );
}
