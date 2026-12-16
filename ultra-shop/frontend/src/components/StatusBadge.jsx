/** Pastille de statut (nom historique) : voir StatusPill dans components/ui/Badge.jsx. kind = order | payment | return | shipment. */
import { StatusPill } from './ui/Badge.jsx';

export default function StatusBadge({ status, kind = 'order' }) {
    return <StatusPill status={status} kind={kind} />;
}
