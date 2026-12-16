import { Link } from 'react-router';
import { ErrorState, Skeleton } from '../components/ui/States.jsx';
import { useApi } from '../hooks/useApi.js';
import { usePageTitle } from '../hooks/usePageTitle.js';
import { useSort } from './useSort.jsx';

/** Tableau de bord : jour (UTC), 30 jours, travail en attente, stock bas, top 5. */
export default function DashboardPage() {
    usePageTitle('Admin dashboard');
    const { data: s, error, loading } = useApi('/admin/stats');

    if (error) return <ErrorState title="The dashboard could not be loaded" message={error.message} />;
    if (loading || !s) {
        return (
            <section aria-busy="true">
                <h1>Dashboard</h1>
                <div className="stat-row">{[0, 1, 2, 3].map((i) => <Skeleton key={i} className="stat-skeleton" height="5.5rem" />)}</div>
                <p className="visually-hidden" role="status">Loading dashboard…</p>
            </section>
        );
    }

    return (
        <section>
            <h1>Dashboard</h1>
            <p className="muted admin-intro">Day {s.date} (UTC). Revenue in EUR, cancelled orders excluded.</p>
            <div className="stat-row">
                <Stat label="Orders today" value={s.orders_today} />
                <Stat label="Revenue today" value={s.revenue_today.formatted} />
                <Stat label="Orders, 30 days" value={s.orders_30_days} />
                <Stat label="Revenue, 30 days" value={s.revenue_30_days.formatted} />
            </div>
            <div className="stat-row">
                <Stat label="To ship" value={s.workload.to_ship} to="/admin/orders?status=paid" />
                <Stat label="Pending payments" value={s.workload.pending_payments} to="/admin/orders?status=pending" />
                <Stat label="Returns to process" value={s.workload.returns_to_process} to="/admin/returns" />
                <Stat label={`Low stock (≤ ${s.low_stock.threshold})`} value={s.low_stock.total} />
            </div>

            <div className="admin-columns">
                <TopProducts items={s.top_products} />
                <LowStock lowStock={s.low_stock} />
            </div>
        </section>
    );
}

function Stat({ label, value, to }) {
    const content = (<><span className="stat-label">{label}</span><span className="stat-value">{value}</span></>);
    return to ? <Link className="stat stat-link" to={to}>{content}</Link> : <div className="stat">{content}</div>;
}

function TopProducts({ items }) {
    const { rows, header } = useSort(items, { name: (p) => p.name, units: (p) => p.units, revenue: (p) => p.revenue.amount });
    return (
        <div className="admin-card">
            <h2>Top 5 products, 30 days</h2>
            {items.length === 0 ? <p className="muted">No sales in the last 30 days.</p> : (
                <div className="table-wrap">
                    <table className="data-table">
                        <thead><tr>{header('name', 'Product')}{header('units', 'Units', { num: true })}{header('revenue', 'Revenue', { num: true })}</tr></thead>
                        <tbody>
                            {rows.map((p) => (
                                <tr key={p.product_id}>
                                    <td><Link to={`/admin/products/${p.product_id}`}>{p.name}</Link></td>
                                    <td className="num">{p.units}</td>
                                    <td className="num">{p.revenue.formatted}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
        </div>
    );
}

function LowStock({ lowStock }) {
    const { rows, header } = useSort(lowStock.items, { name: (v) => [v.name, v.color, v.size], sku: (v) => v.sku, stock: (v) => v.stock_qty });
    return (
        <div className="admin-card">
            <h2>Low stock</h2>
            {lowStock.items.length === 0 ? <p className="muted">No active variant at {lowStock.threshold} or below.</p> : (
                <div className="table-wrap">
                    <table className="data-table">
                        <thead><tr>{header('name', 'Variant')}{header('sku', 'SKU')}{header('stock', 'Stock', { num: true })}</tr></thead>
                        <tbody>
                            {rows.map((v) => (
                                <tr key={v.variant_id}>
                                    <td><Link to={`/admin/products/${v.product_id}`}>{v.name}</Link> <span className="muted">({v.color}, {v.size})</span>{!v.product_active && <span className="hint"> · product inactive</span>}</td>
                                    <td>{v.sku}</td>
                                    <td className={`num ${v.stock_qty === 0 ? 'text-ko' : ''}`}>{v.stock_qty}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
            {lowStock.total > lowStock.items.length && <p className="muted small">{lowStock.total - lowStock.items.length} more not shown.</p>}
        </div>
    );
}
