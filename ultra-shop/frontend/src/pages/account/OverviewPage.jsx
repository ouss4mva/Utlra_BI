import { Link } from 'react-router';
import { StatusPill } from '../../components/ui/Badge.jsx';
import { EmptyState, ErrorState, Skeleton } from '../../components/ui/States.jsx';
import { useApi } from '../../hooks/useApi.js';
import { usePageTitle } from '../../hooks/usePageTitle.js';
import { formatDate, LOYALTY_LABELS } from '../../utils/format.js';

/** "source / medium / campaign", "-" pour une valeur absente, "—" sans UTM. */
function utmText(utm) {
    if (!utm) return '—';
    return [utm.source, utm.medium, utm.campaign].map((v) => v ?? '-').join(' / ');
}

/** Squelette commun aux pages de l'espace client. */
export function AccountSkeleton({ label }) {
    return (
        <section aria-busy="true">
            <Skeleton width="40%" height="2.5rem" />
            <div className="stat-row" style={{ marginTop: '2rem' }}>
                {[0, 1, 2].map((i) => <Skeleton key={i} className="stat" height="6rem" />)}
            </div>
            <p className="visually-hidden" role="status">{label}</p>
        </section>
    );
}

/** Vue d'ensemble : prénom, palier de fidélité, 3 dernières commandes, retours en cours (GET /api/v1/account). */
export default function OverviewPage() {
    usePageTitle('My account');
    const { data, error, loading } = useApi('/account');

    if (loading) return <AccountSkeleton label="Loading your account…" />;
    if (error) return <ErrorState title="Your account could not be loaded" message={error.message} />;

    const { profile, recent_orders: orders, open_returns: openReturns, currency, attribution } = data;
    return (
        <section className="account-overview">
            <header className="account-head">
                <h1>Hello, {profile.first_name}</h1>
                <p className="muted">Your orders, returns and details in one place.</p>
            </header>
            <div className="stat-row">
                <div className="stat">
                    <span className="stat-label">Membership</span>
                    <span className={`stat-value tier tier-${profile.loyalty_tier}`}>{LOYALTY_LABELS[profile.loyalty_tier] ?? profile.loyalty_tier}</span>
                </div>
                <div className="stat">
                    <span className="stat-label">Returns in progress</span>
                    <span className="stat-value">{openReturns}</span>
                    {openReturns > 0 && <Link to="/account/returns" className="stat-foot">See returns</Link>}
                </div>
                <div className="stat">
                    <span className="stat-label">Shopping currency</span>
                    <span className="stat-value">{currency}</span>
                    <span className="stat-foot muted">{profile.city_name}, {profile.country_name}</span>
                </div>
            </div>

            <div className="section-head">
                <h2>Recent orders</h2>
                {orders.length > 0 && <Link to="/account/orders">All orders</Link>}
            </div>
            {orders.length === 0 ? (
                <EmptyState title="No orders yet." action={<Link className="button button-primary" to="/shop">Start shopping</Link>} />
            ) : <OrderTable orders={orders} />}

            <details className="card attribution">
                <summary>Visit attribution <span className="hint">(for testing)</span></summary>
                <dl className="details">
                    <dt>First visit (source / medium / campaign)</dt><dd>{utmText(attribution.first)}</dd>
                    <dt>Last visit (source / medium / campaign)</dt><dd>{utmText(attribution.last)}</dd>
                </dl>
            </details>
        </section>
    );
}

/** Tableau de commandes (vue d'ensemble et liste). Sur mobile, chaque ligne devient une fiche (data-label). */
export function OrderTable({ orders }) {
    return (
        <div className="table-wrap table-stack-wrap">
            <table className="data-table table-stack">
                <thead>
                    <tr><th scope="col">Order</th><th scope="col">Date</th><th scope="col">Status</th><th scope="col">Items</th><th scope="col" className="num">Total</th></tr>
                </thead>
                <tbody>
                    {orders.map((o) => (
                        <tr key={o.id}>
                            <td data-label="Order"><Link to={`/account/orders/${o.id}`} className="strong-link">{o.number}</Link></td>
                            <td data-label="Date">{formatDate(o.ordered_at)}</td>
                            <td data-label="Status"><StatusPill status={o.status} /></td>
                            <td data-label="Items">{o.item_count}</td>
                            <td data-label="Total" className="num">{o.total.formatted} <span className="muted">{o.currency}</span></td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}
