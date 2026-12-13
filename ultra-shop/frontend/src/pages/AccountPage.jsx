import { useApi } from '../hooks/useApi.js';
import { usePageTitle } from '../hooks/usePageTitle.js';

/** "source / medium / campaign", "-" pour une valeur absente, "—" sans UTM. */
function utmText(utm) {
    if (!utm) {
        return '—';
    }
    return [utm.source, utm.medium, utm.campaign].map((v) => v ?? '-').join(' / ');
}

function capitalize(text) {
    return text ? text.charAt(0).toUpperCase() + text.slice(1) : '';
}

/** Espace client (provisoire) : GET /api/v1/account. */
export default function AccountPage() {
    usePageTitle('My account');
    const { data, error, loading } = useApi('/account');

    if (loading) {
        return <p className="muted">Loading your account…</p>;
    }
    if (error) {
        return <div className="flash flash-error" role="alert">{error.message}</div>;
    }

    const { user, currency, attribution } = data;
    return (
        <section>
            <h1>My account</h1>
            <p className="lead">Hello, {user.first_name}.</p>

            <div className="panel">
                <h2>Profile</h2>
                <dl className="details">
                    <dt>Name</dt><dd>{user.first_name} {user.last_name}</dd>
                    <dt>Email</dt><dd>{user.email}</dd>
                    <dt>City</dt><dd>{user.city_name}, {user.country_name}</dd>
                    <dt>Shopping currency</dt><dd>{currency}</dd>
                    <dt>Membership</dt>
                    <dd>{capitalize(user.loyalty_tier)}{user.role === 'admin' ? ' · administrator' : ''}</dd>
                </dl>
            </div>

            <div className="panel">
                <h2>Orders, returns and reviews</h2>
                <p className="muted">Coming soon.</p>
            </div>

            <div className="panel">
                <h2>Visit attribution <span className="hint">(provisional, for testing)</span></h2>
                <dl className="details">
                    <dt>First visit (source / medium / campaign)</dt><dd>{utmText(attribution.first)}</dd>
                    <dt>Last visit (source / medium / campaign)</dt><dd>{utmText(attribution.last)}</dd>
                </dl>
            </div>
        </section>
    );
}
