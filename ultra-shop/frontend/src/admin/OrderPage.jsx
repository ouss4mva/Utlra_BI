import { useState } from 'react';
import { Link, useParams } from 'react-router';
import { api } from '../api/client.js';
import Alert from '../components/Alert.jsx';
import Field from '../components/Field.jsx';
import StatusBadge from '../components/StatusBadge.jsx';
import { useApi } from '../hooks/useApi.js';
import { usePageTitle } from '../hooks/usePageTitle.js';
import NotFoundPage from '../pages/NotFoundPage.jsx';
import { formatDateTime, METHOD_LABELS, REASON_LABELS } from '../utils/format.js';
import Icon from '../components/ui/Icon.jsx';
import { ErrorState } from '../components/ui/States.jsx';
import { useAction } from './useAction.js';

const ACTION_LABELS = { mark_paid: 'Mark as paid', ship: 'Ship', deliver: 'Mark as delivered', cancel: 'Cancel order' };
const ACTION_DONE = { mark_paid: 'marked as paid', ship: 'shipped', deliver: 'marked as delivered', cancel: 'cancelled' };

/**
 * Détail d'une commande. Seules les actions renvoyées par l'API (allowed_actions) sont proposées ;
 * PHP revérifie tout sous verrou (409 si la commande a changé entre-temps).
 */
export default function OrderPage() {
    const { id } = useParams();
    const valid = /^\d{1,9}$/.test(id);
    const [version, setVersion] = useState(0);
    const { data: order, error, loading } = useApi(valid ? `/admin/orders/${id}?v=${version}` : null, { keepPrevious: true });
    const [notice, setNotice] = useState(null);
    usePageTitle(order ? `Admin ${order.number}` : 'Admin order');

    if (!valid || error?.status === 404) return <NotFoundPage />;
    if (error) return <ErrorState title="This order could not be loaded" message={error.message} />;
    if (!order) return <p className="muted" role="status">{loading ? 'Loading order…' : ''}</p>;

    const done = (message) => {
        setNotice(message);
        setVersion((v) => v + 1);
    };

    return (
        <section className="order-detail">
            <p className="back-link"><Link to="/admin/orders" className="link-back"><Icon name="arrow" size={16} className="icon-flip" /> Orders</Link></p>
            <div className="order-head">
                <div>
                    <h1>Order {order.number}</h1>
                    <p className="muted">Placed on {formatDateTime(order.ordered_at)} · {order.customer.first_name} {order.customer.last_name} ({order.customer.email})</p>
                </div>
                <StatusBadge status={order.status} />
            </div>
            {notice && <Alert type={notice.type}>{notice.text}</Alert>}
            <Actions order={order} onDone={done} />

            <div className="order-columns">
                <div className="card">
                    <h2 className="card-title">Payment</h2>
                    <p>{METHOD_LABELS[order.payment?.method] ?? '—'} · <StatusBadge kind="payment" status={order.payment?.status} /></p>
                    {order.payment?.paid_at && <p className="muted">Paid on {formatDateTime(order.payment.paid_at)}</p>}
                    {order.payment?.status === 'refunded' && order.payment.method === 'paypal' && (
                        <p className="hint">Recorded as refunded here only: send the refund from the PayPal dashboard.</p>
                    )}
                </div>
                <div className="card">
                    <h2 className="card-title">Delivery address</h2>
                    <p>{order.address.line}<br />{order.address.postal_code} {order.address.city}<br />{order.address.country}</p>
                </div>
                <div className="card">
                    <h2 className="card-title">Shipment</h2>
                    {order.shipment ? (
                        <dl className="details">
                            <dt>Carrier</dt><dd>{order.shipment.carrier}</dd>
                            <dt>Tracking</dt><dd>{order.shipment.tracking_number ?? '—'}</dd>
                            <dt>Status</dt><dd><StatusBadge kind="shipment" status={order.shipment.status} /></dd>
                            <dt>Shipped</dt><dd>{formatDateTime(order.shipment.shipped_at)}</dd>
                            <dt>Delivered</dt><dd>{formatDateTime(order.shipment.delivered_at)}</dd>
                        </dl>
                    ) : <p className="muted">Not shipped yet.</p>}
                </div>
                <div className="card">
                    <h2 className="card-title">Analytics</h2>
                    <dl className="details">
                        <dt>Currency</dt><dd>{order.currency} (1 = {order.fx_rate_to_eur} EUR)</dd>
                        <dt>Device</dt><dd>{order.device}</dd>
                        <dt>UTM</dt><dd>{[order.utm.source, order.utm.medium, order.utm.campaign].filter(Boolean).join(' / ') || '—'}</dd>
                        <dt>Coupon</dt><dd>{order.coupon ?? '—'}</dd>
                    </dl>
                </div>
            </div>

            <div className="section-head"><h2>Items</h2></div>
            <div className="table-wrap">
            <table className="data-table">
                <thead>
                    <tr><th scope="col">Product</th><th scope="col">Size</th><th scope="col">Colour</th><th scope="col" className="num">Qty</th><th scope="col" className="num">Unit price</th><th scope="col" className="num">Discount</th><th scope="col" className="num">Line total</th></tr>
                </thead>
                <tbody>
                    {order.lines.map((l) => (
                        <tr key={l.order_item_id}>
                            <td><Link to={`/admin/products/${l.product_id}`}>{l.name}</Link></td>
                            <td>{l.size}</td><td>{l.color}</td>
                            <td className="num">{l.quantity}</td>
                            <td className="num">{l.unit_price.formatted}</td>
                            <td className="num">{l.discount.amount > 0 ? `−${l.discount.formatted}` : '—'}</td>
                            <td className="num">{l.line_total.formatted}</td>
                        </tr>
                    ))}
                </tbody>
            </table>
            </div>
            <dl className="summary order-totals">
                <dt>Subtotal</dt><dd>{order.subtotal.formatted}</dd>
                {order.discount.amount > 0 && (<><dt>Discount{order.coupon ? ` (${order.coupon})` : ''}</dt><dd>−{order.discount.formatted}</dd></>)}
                <dt>Shipping</dt><dd>{order.shipping_fee.amount === 0 ? 'Free' : order.shipping_fee.formatted}</dd>
                <dt className="summary-total">Total ({order.currency})</dt><dd className="summary-total">{order.total.formatted}</dd>
            </dl>

            {order.returns.length > 0 && (
                <>
                    <div className="section-head"><h2>Returns</h2></div>
                    <ul className="plain-list">
                        {order.returns.map((r) => (
                            <li key={r.id}>{r.quantity} × {r.product.name} ({r.product.color}, {r.product.size}) · {REASON_LABELS[r.reason] ?? r.reason} · {r.refund.formatted} · <StatusBadge kind="return" status={r.status} /></li>
                        ))}
                    </ul>
                    <p><Link to={`/admin/returns?q=${order.number}`}>Process these returns</Link></p>
                </>
            )}
        </section>
    );
}

/** Boutons des seules actions permises ; expédition avec formulaire ; annulation avec confirmation. */
function Actions({ order, onDone }) {
    const send = useAction();
    const [mode, setMode] = useState(null); // 'ship' | 'cancel' | null
    const [shipping, setShipping] = useState({ carrier: '', tracking_number: '' });
    const actions = order.allowed_actions;

    async function run(action, extra = {}) {
        const result = await send.run(
            () => api(`/admin/orders/${order.id}/action`, { method: 'POST', body: { action, ...extra } }),
            null,
            // 409 : la commande a changé (autre admin, autre onglet) -> message et relecture de l'état réel
            (message, err) => { if (err.status === 409) onDone({ type: 'error', text: message }); },
        );
        if (result) {
            setMode(null);
            onDone({ type: 'success', text: `Order ${order.number} ${ACTION_DONE[action]}.` });
        }
    }

    if (actions.length === 0) {
        return <p className="muted">No action available: this order is {order.status}.</p>;
    }

    return (
        <div className="panel admin-panel">
            <h2>Actions</h2>
            {send.error && <Alert type="error">{send.error}</Alert>}
            {mode === null && (
                <p className="button-row">
                    {actions.map((a) => (
                        <button key={a} type="button" disabled={send.busy}
                            className={`button button-small ${a === 'cancel' ? 'button-secondary' : 'button-dark'}`}
                            onClick={() => (a === 'ship' || a === 'cancel' ? setMode(a) : run(a))}>
                            {send.busy ? 'Saving…' : ACTION_LABELS[a]}
                        </button>
                    ))}
                </p>
            )}
            {mode === 'ship' && (
                <form onSubmit={(e) => { e.preventDefault(); run('ship', shipping); }} noValidate>
                    <div className="form-row">
                        <Field id="ship-carrier" label="Carrier" error={send.fields.carrier}>
                            <select value={shipping.carrier} onChange={(e) => setShipping((s) => ({ ...s, carrier: e.target.value }))}>
                                <option value="">Choose a carrier</option>
                                {order.carriers.map((c) => <option key={c} value={c}>{c}</option>)}
                            </select>
                        </Field>
                        <Field id="ship-tracking" label="Tracking number" hint="(6 to 40 letters or digits)" error={send.fields.tracking_number}>
                            <input value={shipping.tracking_number} maxLength={40} onChange={(e) => setShipping((s) => ({ ...s, tracking_number: e.target.value }))} />
                        </Field>
                    </div>
                    <button type="submit" className="button button-small" disabled={send.busy}>{send.busy ? 'Shipping…' : 'Confirm shipment'}</button>{' '}
                    <button type="button" className="link-button" onClick={() => { setMode(null); send.reset(); }} disabled={send.busy}>Back</button>
                </form>
            )}
            {mode === 'cancel' && (
                <div className="cancel-box">
                    <p>
                        Cancel order {order.number}? The items go back to stock, the coupon use is released and the payment
                        becomes {order.payment?.status === 'paid' ? '“refunded”' : '“failed”'}.
                        {order.payment?.status === 'paid' && order.payment.method === 'paypal' && ' PayPal is not refunded automatically: do it from the PayPal dashboard.'}
                    </p>
                    <p>
                        <button type="button" className="button button-small button-danger" onClick={() => run('cancel')} disabled={send.busy}>{send.busy ? 'Cancelling…' : 'Yes, cancel the order'}</button>{' '}
                        <button type="button" className="link-button" onClick={() => setMode(null)} disabled={send.busy}>Keep the order</button>
                    </p>
                </div>
            )}
        </div>
    );
}
