import { Link } from 'react-router';
import Alert from '../components/Alert.jsx';
import { useApi } from '../hooks/useApi.js';
import { usePageTitle } from '../hooks/usePageTitle.js';

/** Tableau de bord : jour (UTC), 30 jours, travail en attente, stock bas, top 5. */
export default function DashboardPage() {
    usePageTitle('Admin dashboard');
    const { data: s, error, loading } = useApi('/admin/stats');

    if (error) return <Alert type="error">{error.message}</Alert>;
    if (loading || !s) return <p className="muted">Loading dashboard…</p>;

    return (
        <section>
            <h1>Dashboard</h1>
            <p className="muted">Day {s.date} (UTC). Revenue in EUR, cancelled orders excluded.</p>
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
                <div>
                    <h2>Top 5 products, 30 days</h2>
                    {s.top_products.length === 0 ? <p className="muted">No sales in the last 30 days.</p> : (
                        <table className="data-table">
                            <thead><tr><th scope="col">Product</th><th scope="col" className="num">Units</th><th scope="col" className="num">Revenue</th></tr></thead>
                            <tbody>
                                {s.top_products.map((p) => (
                                    <tr key={p.product_id}>
                                        <td><Link to={`/admin/products/${p.product_id}`}>{p.name}</Link></td>
                                        <td className="num">{p.units}</td>
                                        <td className="num">{p.revenue.formatted}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    )}
                </div>
                <div>
                    <h2>Low stock</h2>
                    {s.low_stock.items.length === 0 ? <p className="muted">No active variant at {s.low_stock.threshold} or below.</p> : (
                        <table className="data-table">
                            <thead><tr><th scope="col">Variant</th><th scope="col">SKU</th><th scope="col" className="num">Stock</th></tr></thead>
                            <tbody>
                                {s.low_stock.items.map((v) => (
                                    <tr key={v.variant_id}>
                                        <td><Link to={`/admin/products/${v.product_id}`}>{v.name}</Link> <span className="muted">({v.color}, {v.size})</span>{!v.product_active && <span className="hint"> · product inactive</span>}</td>
                                        <td>{v.sku}</td>
                                        <td className={`num ${v.stock_qty === 0 ? 'text-ko' : ''}`}>{v.stock_qty}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    )}
                    {s.low_stock.total > s.low_stock.items.length && <p className="muted">{s.low_stock.total - s.low_stock.items.length} more not shown.</p>}
                </div>
            </div>
        </section>
    );
}

function Stat({ label, value, to }) {
    const content = (<><span className="stat-label">{label}</span><span className="stat-value">{value}</span></>);
    return to ? <Link className="stat stat-link" to={to}>{content}</Link> : <div className="stat">{content}</div>;
}
