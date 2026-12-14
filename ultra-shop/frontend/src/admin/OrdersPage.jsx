import { Link, useNavigate, useSearchParams } from 'react-router';
import Alert from '../components/Alert.jsx';
import Pagination from '../components/Pagination.jsx';
import StatusBadge from '../components/StatusBadge.jsx';
import { useApi } from '../hooks/useApi.js';
import { usePageTitle } from '../hooks/usePageTitle.js';
import { useSort } from './useSort.jsx';
import { formatDateTime, METHOD_LABELS, ORDER_STATUS_LABELS } from '../utils/format.js';

/** Commandes : filtres statut et dates (UTC), recherche ULT-000123 ou e-mail ; 20 par page. */
export default function OrdersPage() {
    usePageTitle('Admin orders');
    const [params] = useSearchParams();
    const navigate = useNavigate();
    const { data: orders, meta, error, loading } = useApi(`/admin/orders?${params.toString()}`);
    const { rows, header } = useSort(orders, {
        number: (o) => o.number, date: (o) => o.ordered_at, customer: (o) => o.customer.name,
        payment: (o) => o.payment?.status, items: (o) => o.item_count, total: (o) => [o.total.currency ?? o.currency, o.total.amount], status: (o) => o.status,
    });

    function apply(event) {
        event.preventDefault();
        const form = event.currentTarget;
        const next = new URLSearchParams();
        for (const key of ['status', 'from', 'to', 'q']) {
            const value = form[key].value.trim();
            if (value !== '') next.set(key, value);
        }
        navigate(`/admin/orders?${next.toString()}`);
    }

    return (
        <section>
            <h1>Orders</h1>
            <form className="toolbar toolbar-wrap" role="search" onSubmit={apply} key={params.toString()}>
                <label htmlFor="o-status">Status</label>
                <select id="o-status" className="input select" name="status" defaultValue={params.get('status') ?? ''}>
                    <option value="">All</option>
                    {Object.entries(ORDER_STATUS_LABELS).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
                </select>
                <label htmlFor="o-from">From</label>
                <input id="o-from" className="input" name="from" type="date" defaultValue={params.get('from') ?? ''} />
                <label htmlFor="o-to">To</label>
                <input id="o-to" className="input" name="to" type="date" defaultValue={params.get('to') ?? ''} />
                <label htmlFor="o-q" className="visually-hidden">Search</label>
                <input id="o-q" className="input" name="q" type="search" placeholder="ULT-000123 or email" defaultValue={params.get('q') ?? ''} />
                <button type="submit" className="button button-small button-secondary">Filter</button>
                {params.toString() !== '' && <Link to="/admin/orders">Reset</Link>}
            </form>

            {error && <Alert type="error">{error.status === 422 ? Object.values(error.fields).join(' ') || error.message : error.message}</Alert>}
            {loading && <p className="muted" role="status">Loading orders…</p>}
            {orders && orders.length === 0 && <p className="muted">No order matches these filters.</p>}
            {orders && orders.length > 0 && (
                <>
                    <p className="muted table-count">{meta.total} order{meta.total === 1 ? '' : 's'} <span className="hint">· click a column to sort this page</span></p>
                    <div className="table-wrap">
                    <table className="data-table">
                        <thead>
                            <tr>{header('number', 'Order')}{header('date', 'Date')}{header('customer', 'Customer')}{header('payment', 'Payment')}{header('items', 'Items', { num: true })}{header('total', 'Total', { num: true })}{header('status', 'Status')}</tr>
                        </thead>
                        <tbody>
                            {rows.map((o) => (
                                <tr key={o.id}>
                                    <td><Link to={`/admin/orders/${o.id}`}>{o.number}</Link></td>
                                    <td>{formatDateTime(o.ordered_at)}</td>
                                    <td>{o.customer.name}<br /><span className="hint">{o.customer.email}</span></td>
                                    <td>{METHOD_LABELS[o.payment?.method] ?? '—'} <StatusBadge kind="payment" status={o.payment?.status} /></td>
                                    <td className="num">{o.item_count}</td>
                                    <td className="num">{o.total.formatted}</td>
                                    <td><StatusBadge status={o.status} /></td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    </div>
                    <Pagination meta={meta} searchParams={params} basePath="/admin/orders" />
                </>
            )}
        </section>
    );
}
