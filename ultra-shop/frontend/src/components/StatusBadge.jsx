/** Pastille de statut colorée : kind = order | payment | return | shipment. */
import { ORDER_STATUS_LABELS, PAYMENT_STATUS_LABELS, RETURN_STATUS_LABELS, SHIPMENT_STATUS_LABELS } from '../utils/format.js';

const LABELS = { order: ORDER_STATUS_LABELS, payment: PAYMENT_STATUS_LABELS, return: RETURN_STATUS_LABELS, shipment: SHIPMENT_STATUS_LABELS };

export default function StatusBadge({ status, kind = 'order' }) {
    if (!status) return <span className="muted">—</span>;
    return <span className={`badge badge-${kind}-${status}`}>{LABELS[kind]?.[status] ?? status}</span>;
}
