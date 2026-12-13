import { useSearchParams } from 'react-router';
import Alert from '../../components/Alert.jsx';
import Pagination from '../../components/Pagination.jsx';
import { useApi } from '../../hooks/useApi.js';
import { usePageTitle } from '../../hooks/usePageTitle.js';
import { ORDER_STATUS_LABELS } from '../../utils/format.js';
import { OrderTable } from './OverviewPage.jsx';

/** Mes commandes : filtre par statut, 10 par page (GET /api/v1/account/orders?status=&page=). */
export default function OrdersPage() {
    usePageTitle('My orders');
    const [params, setParams] = useSearchParams();
    const status = params.get('status') ?? '';
    const page = params.get('page') ?? '1';
    const query = new URLSearchParams({ ...(status ? { status } : {}), page }).toString();
    const { data: orders, meta, error, loading } = useApi(`/account/orders?${query}`);

    function chooseStatus(value) {
        const next = new URLSearchParams();
        if (value) next.set('status', value);
        setParams(next); // nouveau filtre : retour à la page 1
    }

    return (
        <section>
            <h1>My orders</h1>
            <div className="toolbar">
                <label htmlFor="status-filter">Status</label>
                <select id="status-filter" value={status} onChange={(e) => chooseStatus(e.target.value)}>
                    <option value="">All orders</option>
                    {Object.entries(ORDER_STATUS_LABELS).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
                </select>
                {meta && <span className="muted">{meta.total} order{meta.total === 1 ? '' : 's'}</span>}
            </div>
            {error && <Alert type="error">{error.message}</Alert>}
            {loading && <p className="muted">Loading orders…</p>}
            {orders && orders.length === 0 && <p className="empty-state">No orders{status ? ` with status “${ORDER_STATUS_LABELS[status] ?? status}”` : ''}.</p>}
            {orders && orders.length > 0 && <OrderTable orders={orders} />}
            <Pagination meta={meta} searchParams={params} basePath="/account/orders" />
        </section>
    );
}
