import { Link, useSearchParams } from 'react-router';
import Pagination from '../../components/Pagination.jsx';
import { StatusPill } from '../../components/ui/Badge.jsx';
import { EmptyState, ErrorState } from '../../components/ui/States.jsx';
import { useApi } from '../../hooks/useApi.js';
import { usePageTitle } from '../../hooks/usePageTitle.js';
import { formatDate, REASON_LABELS } from '../../utils/format.js';
import { AccountSkeleton } from './OverviewPage.jsx';

/** Mes retours : produit, quantité, motif, montant, statut, dates (GET /api/v1/account/returns). */
export default function ReturnsPage() {
    usePageTitle('My returns');
    const [params] = useSearchParams();
    const { data: returns, meta, error, loading } = useApi(`/account/returns?page=${encodeURIComponent(params.get('page') ?? '1')}`);

    return (
        <section>
            <header className="account-head">
                <h1>My returns</h1>
                <p className="muted">To return an item, open the delivered order and use “Return” on the line.</p>
            </header>
            {error && <ErrorState title="Your returns could not be loaded" message={error.message} />}
            {loading && <AccountSkeleton label="Loading returns…" />}
            {returns && returns.length === 0 && (
                <EmptyState title="No returns yet." action={<Link className="button button-secondary" to="/account/orders">View my orders</Link>}>
                    <p>Items can be returned within 30 days of delivery.</p>
                </EmptyState>
            )}
            {returns && returns.length > 0 && (
                <div className="table-wrap table-stack-wrap">
                    <table className="data-table table-stack">
                        <thead>
                            <tr>
                                <th scope="col">Product</th><th scope="col">Order</th><th scope="col">Qty</th><th scope="col">Reason</th>
                                <th scope="col" className="num">Refund</th><th scope="col">Status</th><th scope="col">Requested</th><th scope="col">Refunded</th>
                            </tr>
                        </thead>
                        <tbody>
                            {returns.map((r) => (
                                <tr key={r.id}>
                                    <td data-label="Product"><Link to={`/products/${r.product.slug}`} className="strong-link">{r.product.name}</Link> <span className="muted">({r.product.color}, {r.product.size})</span></td>
                                    <td data-label="Order"><Link to={`/account/orders/${r.order_id}`}>{r.order_number}</Link></td>
                                    <td data-label="Qty">{r.quantity}</td>
                                    <td data-label="Reason">{REASON_LABELS[r.reason] ?? r.reason}</td>
                                    <td data-label="Refund" className="num">{r.refund.formatted}</td>
                                    <td data-label="Status"><StatusPill kind="return" status={r.status} /></td>
                                    <td data-label="Requested">{formatDate(r.requested_at)}</td>
                                    <td data-label="Refunded">{formatDate(r.refunded_at)}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
            <Pagination meta={meta} searchParams={params} basePath="/account/returns" />
        </section>
    );
}
