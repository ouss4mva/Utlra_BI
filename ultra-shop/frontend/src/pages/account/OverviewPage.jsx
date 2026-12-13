import { Link } from 'react-router';
import Alert from '../../components/Alert.jsx';
import StatusBadge from '../../components/StatusBadge.jsx';
import { useApi } from '../../hooks/useApi.js';
import { usePageTitle } from '../../hooks/usePageTitle.js';
import { formatDate, LOYALTY_LABELS } from '../../utils/format.js';

/** "source / medium / campaign", "-" pour une valeur absente, "—" sans UTM. */
function utmText(utm) {
    if (!utm) return '—';
    return [utm.source, utm.medium, utm.campaign].map((v) => v ?? '-').join(' / ');
}

/** Vue d'ensemble : prénom, palier de fidélité, 3 dernières commandes, retours en cours (GET /api/v1/account). */
export default function OverviewPage() {
    usePageTitle('My account');
    const { data, error, loading } = useApi('/account');

    if (loading) return <p className="muted">Loading your account…</p>;
    if (error) return <Alert type="error">{error.message}</Alert>;

    const { profile, recent_orders: orders, open_returns: openReturns, currency, attribution } = data;
    return (
        <section>
            <h1>Hello, {profile.first_name}</h1>
            <div className="stat-row">
                <div className="stat">
                    <span className="stat-label">Membership</span>
                    <span className={`stat-value tier tier-${profile.loyalty_tier}`}>{LOYALTY_LABELS[profile.loyalty_tier] ?? profile.loyalty_tier}</span>
                </div>
                <div className="stat">
                    <span className="stat-label">Returns in progress</span>
                    <span className="stat-value">{openReturns}</span>
                    {openReturns > 0 && <Link to="/account/returns">See returns</Link>}
                </div>
                <div className="stat">
                    <span className="stat-label">Shopping currency</span>
                    <span className="stat-value">{currency}</span>
                    <span className="muted">{profile.city_name}, {profile.country_name}</span>
                </div>
            </div>

            <div className="section-head">
                <h2>Recent orders</h2>
                {orders.length > 0 && <Link to="/account/orders">All orders</Link>}
            </div>
            {orders.length === 0 ? (
                <p className="empty-state">No orders yet. <Link to="/shop">Start shopping</Link></p>
            ) : <OrderTable orders={orders} />}

            <div className="panel">
                <h2>Visit attribution <span className="hint">(for testing)</span></h2>
                <dl className="details">
                    <dt>First visit (source / medium / campaign)</dt><dd>{utmText(attribution.first)}</dd>
                    <dt>Last visit (source / medium / campaign)</dt><dd>{utmText(attribution.last)}</dd>
                </dl>
            </div>
        </section>
    );
}

/** Tableau de commandes (vue d'ensemble et liste). */
export function OrderTable({ orders }) {
    return (
        <table className="data-table">
            <thead>
                <tr><th scope="col">Order</th><th scope="col">Date</th><th scope="col">Status</th><th scope="col">Items</th><th scope="col" className="num">Total</th></tr>
            </thead>
            <tbody>
                {orders.map((o) => (
                    <tr key={o.id}>
                        <td><Link to={`/account/orders/${o.id}`}>{o.number}</Link></td>
                        <td>{formatDate(o.ordered_at)}</td>
                        <td><StatusBadge status={o.status} /></td>
                        <td>{o.item_count}</td>
                        <td className="num">{o.total.formatted} <span className="muted">{o.currency}</span></td>
                    </tr>
                ))}
            </tbody>
        </table>
    );
}
