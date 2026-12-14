import { useState } from 'react';
import { Link, useNavigate, useSearchParams } from 'react-router';
import { api } from '../api/client.js';
import Alert from '../components/Alert.jsx';
import Pagination from '../components/Pagination.jsx';
import StatusBadge from '../components/StatusBadge.jsx';
import { useApi } from '../hooks/useApi.js';
import { usePageTitle } from '../hooks/usePageTitle.js';
import { formatDate, REASON_LABELS, RETURN_REASONS, RETURN_STATUS_LABELS } from '../utils/format.js';
import { useAction } from './useAction.js';
import { useSort } from './useSort.jsx';

const TRANSITION_LABELS = { approved: 'Approve', rejected: 'Reject', received: 'Mark received', refunded: 'Mark refunded' };

/**
 * Retours : à traiter d'abord ; filtres statut, motif, recherche (commande ou e-mail).
 * Chaque ligne ne propose que les transitions permises (allowed_transitions).
 */
export default function ReturnsPage() {
    usePageTitle('Admin returns');
    const [params] = useSearchParams();
    const navigate = useNavigate();
    const [version, setVersion] = useState(0);
    const [notice, setNotice] = useState(null);
    const query = new URLSearchParams(params);
    query.set('v', String(version));
    const { data: returns, meta, error, loading } = useApi(`/admin/returns?${query.toString()}`, { keepPrevious: true });
    const send = useAction();
    const { rows, header } = useSort(returns, {
        id: (r) => r.id, order: (r) => r.order_number, item: (r) => r.product.name, reason: (r) => r.reason,
        refund: (r) => [r.refund.currency, r.refund.amount], requested: (r) => r.requested_at, status: (r) => r.status,
    });

    function apply(event) {
        event.preventDefault();
        const form = event.currentTarget;
        const next = new URLSearchParams();
        for (const key of ['status', 'reason', 'q']) {
            const value = form[key].value.trim();
            if (value !== '') next.set(key, value);
        }
        navigate(`/admin/returns?${next.toString()}`);
    }

    async function transition(ret, status) {
        const done = await send.run(
            () => api(`/admin/returns/${ret.id}/transition`, { method: 'POST', body: { status } }),
            null,
            (message, err) => { if (err.status === 409) { setNotice({ type: 'error', text: message }); setVersion((v) => v + 1); } },
        );
        if (done) {
            const stock = status === 'received' ? (done.restocked > 0 ? ` ${done.restocked} item(s) back in stock.` : ' Defective item: not put back in stock.') : '';
            setNotice({ type: 'success', text: `Return #${ret.id} (${ret.order_number}) is now ${RETURN_STATUS_LABELS[status].toLowerCase()}.${stock}` });
            setVersion((v) => v + 1);
        }
    }

    return (
        <section>
            <h1>Returns</h1>
            <p className="muted">Received items go back to stock, except defective ones. The refund amount is fixed when the customer asks; the order payment status does not change.</p>
            <form className="toolbar toolbar-wrap" role="search" onSubmit={apply} key={params.toString()}>
                <label htmlFor="r-status">Status</label>
                <select id="r-status" className="input select" name="status" defaultValue={params.get('status') ?? ''}>
                    <option value="">All</option>
                    {Object.entries(RETURN_STATUS_LABELS).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
                </select>
                <label htmlFor="r-reason">Reason</label>
                <select id="r-reason" className="input select" name="reason" defaultValue={params.get('reason') ?? ''}>
                    <option value="">All</option>
                    {RETURN_REASONS.map(([value, label]) => <option key={value} value={value}>{label}</option>)}
                </select>
                <label htmlFor="r-q" className="visually-hidden">Search</label>
                <input id="r-q" className="input" name="q" type="search" placeholder="ULT-000123 or email" defaultValue={params.get('q') ?? ''} />
                <button type="submit" className="button button-small button-secondary">Filter</button>
                {params.toString() !== '' && <Link to="/admin/returns">Reset</Link>}
            </form>

            {notice && <Alert type={notice.type}>{notice.text}</Alert>}
            {send.error && !notice && <Alert type="error">{send.error}</Alert>}
            {error && <Alert type="error">{error.message}</Alert>}
            {loading && !returns && <p className="muted" role="status">Loading returns…</p>}
            {returns && returns.length === 0 && <p className="muted">No return matches these filters.</p>}
            {returns && returns.length > 0 && (
                <>
                    <div className="table-wrap">
                    <table className="data-table">
                        <thead>
                            <tr>{header('id', '#')}{header('order', 'Order')}{header('item', 'Item')}{header('reason', 'Reason')}{header('refund', 'Refund', { num: true })}{header('requested', 'Requested')}{header('status', 'Status')}<th scope="col"><span className="visually-hidden">Actions</span></th></tr>
                        </thead>
                        <tbody>
                            {rows.map((r) => (
                                <tr key={r.id}>
                                    <td>{r.id}</td>
                                    <td><Link to={`/admin/orders/${r.order_id}`}>{r.order_number}</Link><br /><span className="hint">{r.customer.email}</span></td>
                                    <td>{r.quantity} × {r.product.name}<br /><span className="hint">{r.product.sku} · {r.product.color}, {r.product.size}</span></td>
                                    <td>{REASON_LABELS[r.reason] ?? r.reason}{!r.restocks_on_receipt && <><br /><span className="hint">not restocked</span></>}</td>
                                    <td className="num">{r.refund.formatted}</td>
                                    <td>{formatDate(r.requested_at)}{r.refunded_at && <><br /><span className="hint">refunded {formatDate(r.refunded_at)}</span></>}</td>
                                    <td><StatusBadge kind="return" status={r.status} /></td>
                                    <td className="actions">
                                        {r.allowed_transitions.map((t) => (
                                            <button key={t} type="button" disabled={send.busy}
                                                className={`button button-small ${t === 'rejected' ? 'button-secondary' : 'button-dark'}`}
                                                onClick={() => { setNotice(null); transition(r, t); }}>
                                                {TRANSITION_LABELS[t] ?? t}
                                            </button>
                                        ))}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    </div>
                    <Pagination meta={meta} searchParams={params} basePath="/admin/returns" />
                </>
            )}
        </section>
    );
}
