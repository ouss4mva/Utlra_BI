import { Link, useSearchParams } from 'react-router';
import Alert from '../../components/Alert.jsx';
import Pagination from '../../components/Pagination.jsx';
import StatusBadge from '../../components/StatusBadge.jsx';
import { useApi } from '../../hooks/useApi.js';
import { usePageTitle } from '../../hooks/usePageTitle.js';
import { formatDate, REASON_LABELS } from '../../utils/format.js';

/** Mes retours : produit, quantité, motif, montant, statut, dates (GET /api/v1/account/returns). */
export default function ReturnsPage() {
    usePageTitle('My returns');
    const [params] = useSearchParams();
    const { data: returns, meta, error, loading } = useApi(`/account/returns?page=${encodeURIComponent(params.get('page') ?? '1')}`);

    return (
        <section>
            <h1>My returns</h1>
            <p className="muted">To return an item, open the delivered order and use “Return” on the line.</p>
            {error && <Alert type="error">{error.message}</Alert>}
            {loading && <p className="muted">Loading returns…</p>}
            {returns && returns.length === 0 && <p className="empty-state">No returns yet.</p>}
            {returns && returns.length > 0 && (
                <table className="data-table">
                    <thead>
                        <tr>
                            <th scope="col">Product</th><th scope="col">Order</th><th scope="col">Qty</th><th scope="col">Reason</th>
                            <th scope="col" className="num">Refund</th><th scope="col">Status</th><th scope="col">Requested</th><th scope="col">Refunded</th>
                        </tr>
                    </thead>
                    <tbody>
                        {returns.map((r) => (
                            <tr key={r.id}>
                                <td><Link to={`/products/${r.product.slug}`}>{r.product.name}</Link> <span className="muted">({r.product.color}, {r.product.size})</span></td>
                                <td><Link to={`/account/orders/${r.order_id}`}>{r.order_number}</Link></td>
                                <td>{r.quantity}</td>
                                <td>{REASON_LABELS[r.reason] ?? r.reason}</td>
                                <td className="num">{r.refund.formatted}</td>
                                <td><StatusBadge kind="return" status={r.status} /></td>
                                <td>{formatDate(r.requested_at)}</td>
                                <td>{formatDate(r.refunded_at)}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            )}
            <Pagination meta={meta} searchParams={params} basePath="/account/returns" />
        </section>
    );
}
