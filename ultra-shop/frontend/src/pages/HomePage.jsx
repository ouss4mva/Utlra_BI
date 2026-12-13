import { useApi } from '../hooks/useApi.js';
import { usePageTitle } from '../hooks/usePageTitle.js';

export default function HomePage() {
    usePageTitle('Clothing without borders');
    const countries = useApi('/countries');
    const health = useApi('/health');

    return (
        <>
            <section className="hero">
                <p className="eyebrow">New season</p>
                <h1>Clothing without borders.</h1>
                <p className="lead">
                    Ultra designs essentials for women, men and kids, shipped across five countries in your own currency.
                </p>
                <p><span className="button is-disabled" aria-disabled="true">Shop opening soon</span></p>
            </section>

            <section className="panel">
                <h2>We deliver to</h2>
                {countries.loading && <p className="muted">Loading…</p>}
                {countries.error && <p className="muted">Countries are unavailable right now.</p>}
                {countries.data?.length === 0 && (
                    <p className="muted">
                        No delivery country configured yet. Load the reference data (countries, currencies) to see them here.
                    </p>
                )}
                {countries.data?.length > 0 && (
                    <ul className="country-list">
                        {countries.data.map((country) => (
                            <li key={country.iso_code}>
                                <span className="iso">{country.iso_code}</span>
                                <span className="country-name">{country.name}</span>
                                <span className="currency">{country.currency_symbol} {country.currency_code}</span>
                            </li>
                        ))}
                    </ul>
                )}
            </section>

            <section className="panel status">
                <h2>System status</h2>
                <p>
                    API:{' '}
                    {health.loading && <span className="badge">checking…</span>}
                    {health.data && <span className="badge is-up">online — database {health.data.db}</span>}
                    {health.error && <span className="badge is-down">offline — {health.error.message}</span>}
                </p>
            </section>
        </>
    );
}
