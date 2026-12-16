import { Fragment, useState } from 'react';
import { Link, useParams } from 'react-router';
import { api } from '../../api/client.js';
import Alert from '../../components/Alert.jsx';
import Icon from '../../components/ui/Icon.jsx';
import { ErrorState, Skeleton, SkeletonText } from '../../components/ui/States.jsx';
import ReviewForm from '../../components/ReviewForm.jsx';
import StatusBadge from '../../components/StatusBadge.jsx';
import { useApi } from '../../hooks/useApi.js';
import { usePageTitle } from '../../hooks/usePageTitle.js';
import { formatDate, formatDateTime, METHOD_LABELS, REASON_LABELS, RETURN_REASONS } from '../../utils/format.js';
import NotFoundPage from '../NotFoundPage.jsx';

/**
 * Détail d'une commande (GET /api/v1/account/orders/{id} ; commande d'un autre client : 404).
 * Actions : annuler (virement ou paiement à la livraison non réglé), retourner une ligne éligible, noter un produit reçu.
 * Toutes les règles sont vérifiées par PHP ; la page n'affiche que ce que l'API autorise.
 */
export default function OrderDetailPage() {
    const { id } = useParams();
    const valid = /^\d{1,9}$/.test(id);
    const [version, setVersion] = useState(0); // relecture après une action
    const { data: order, error, loading } = useApi(valid ? `/account/orders/${id}?v=${version}` : null);
    const [notice, setNotice] = useState(null);
    usePageTitle(order ? `Order ${order.number}` : 'Order');

    if (!valid || error?.status === 404) return <NotFoundPage />;
    if (error) return <ErrorState title="This order could not be loaded" message={error.message} />;
    if (loading || !order) {
        return (
            <section className="order-detail" aria-busy="true">
                <Skeleton width="50%" height="2.5rem" />
                <div style={{ marginTop: '2rem' }}><SkeletonText lines={5} /></div>
                <p className="visually-hidden" role="status">Loading order…</p>
            </section>
        );
    }

    const reload = (message) => {
        setNotice(message);
        setVersion((v) => v + 1);
    };
    const reviewable = order.reviews.filter((r) => r.can_review);

    return (
        <section className="order-detail">
            <p className="back-link"><Link to="/account/orders" className="link-back"><Icon name="arrow" size={16} className="icon-flip" /> My orders</Link></p>
            <div className="order-head">
                <div>
                    <h1>Order {order.number}</h1>
                    <p className="muted">Placed on {formatDateTime(order.ordered_at)}</p>
                </div>
                <StatusBadge status={order.status} />
            </div>
            <OrderTimeline order={order} />
            {notice && <Alert type={notice.type}>{notice.text}</Alert>}
            {order.can_cancel && <CancelOrder order={order} onDone={reload} />}

            <div className="order-columns">
                <div className="card">
                    <h2 className="card-title">Payment</h2>
                    <p>{METHOD_LABELS[order.payment?.method] ?? '—'} · <StatusBadge kind="payment" status={order.payment?.status} /></p>
                    {order.payment?.paid_at && <p className="muted small">Paid on {formatDateTime(order.payment.paid_at)}</p>}
                </div>
                <div className="card">
                    <h2 className="card-title">Delivery address</h2>
                    <p>{order.address.line}<br />{order.address.postal_code} {order.address.city}<br />{order.address.country}</p>
                </div>
                <div className="card">
                    <h2 className="card-title">Shipment</h2>
                    {order.shipment ? (
                        <dl className="details details-compact">
                            <dt>Carrier</dt><dd>{order.shipment.carrier}</dd>
                            <dt>Tracking</dt><dd className="tabular">{order.shipment.tracking_number ?? '—'}</dd>
                            <dt>Status</dt><dd><StatusBadge kind="shipment" status={order.shipment.status} /></dd>
                            <dt>Shipped</dt><dd>{formatDate(order.shipment.shipped_at)}</dd>
                            <dt>Delivered</dt><dd>{formatDate(order.shipment.delivered_at)}</dd>
                        </dl>
                    ) : <p className="muted">Not shipped yet.</p>}
                </div>
            </div>

            <div className="section-head"><h2>Items</h2></div>
            <div className="table-wrap table-stack-wrap">
                <table className="data-table order-lines table-stack">
                    <thead>
                        <tr>
                            <th scope="col">Product</th><th scope="col">Size</th><th scope="col">Colour</th><th scope="col">Qty</th>
                            <th scope="col" className="num">Unit price</th><th scope="col" className="num">Discount</th>
                            <th scope="col" className="num">Net</th><th scope="col">Returned</th><th scope="col"><span className="visually-hidden">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        {order.lines.map((line) => <OrderLine key={line.order_item_id} line={line} order={order} onReturned={reload} />)}
                    </tbody>
                </table>
            </div>

            <dl className="summary order-totals">
                <dt>Subtotal</dt><dd>{order.subtotal.formatted}</dd>
                {order.discount.amount > 0 && (<><dt>Discount{order.coupon ? ` (${order.coupon})` : ''}</dt><dd className="summary-discount">−{order.discount.formatted}</dd></>)}
                <dt>Shipping</dt><dd>{order.shipping_fee.amount === 0 ? 'Free' : order.shipping_fee.formatted}</dd>
                <dt className="summary-total">Total ({order.currency})</dt><dd className="summary-total">{order.total.formatted}</dd>
            </dl>

            {order.returns.length > 0 && (
                <section className="order-returns" aria-labelledby="order-returns-title">
                    <div className="section-head"><h2 id="order-returns-title">Returns for this order</h2></div>
                    <ul className="plain-list">
                        {order.returns.map((r) => (
                            <li key={r.id}>
                                <span>{r.quantity} × {r.product.name} <span className="muted">({r.product.color}, {r.product.size})</span> · {REASON_LABELS[r.reason] ?? r.reason} · <span className="tabular">{r.refund.formatted}</span></span>
                                <span className="plain-list-end"><StatusBadge kind="return" status={r.status} /> <span className="muted small">requested {formatDate(r.requested_at)}</span></span>
                            </li>
                        ))}
                    </ul>
                    <p className="muted small">Shipping fees are not refunded.</p>
                </section>
            )}

            {reviewable.length > 0 && (
                <section aria-labelledby="order-reviews-title">
                    <div className="section-head"><h2 id="order-reviews-title">Review your items</h2></div>
                    <div className="review-grid">
                        {reviewable.map((p) => (
                            <div className="card" key={p.product_id}>
                                <ReviewForm compact productId={p.product_id} productName={p.name} review={p.review} />
                            </div>
                        ))}
                    </div>
                </section>
            )}
        </section>
    );
}

/**
 * Frise de la commande : passée, payée, expédiée, livrée (dates fournies par l'API).
 * Commande annulée, refusée ou remboursée : l'étape finale l'indique. Affichage seulement.
 */
function OrderTimeline({ order }) {
    const paidAt = order.payment?.paid_at ?? null;
    const shippedAt = order.shipment?.shipped_at ?? null;
    const deliveredAt = order.shipment?.delivered_at ?? null;
    let steps = [
        { label: 'Placed', date: order.ordered_at },
        { label: 'Paid', date: paidAt },
        { label: 'Shipped', date: shippedAt },
        { label: 'Delivered', date: deliveredAt },
    ];
    const ends = { cancelled: 'Cancelled', failed: 'Payment failed', refunded: 'Refunded' };
    if (ends[order.status]) {
        steps = steps.filter((st) => st.date);
        steps.push({ label: ends[order.status], date: null, end: true });
    }
    const current = steps.findIndex((st) => !st.date && !st.end);
    return (
        <ol className={`order-timeline${ends[order.status] ? ' is-ended' : ''}`} aria-label="Order progress">
            {steps.map((st, i) => {
                const done = Boolean(st.date) || st.end;
                const state = st.end ? 'is-end' : done ? 'is-done' : i === current ? 'is-next' : 'is-todo';
                return (
                    <li key={st.label} className={`timeline-step ${state}`}>
                        <span className="timeline-dot" aria-hidden="true">{done && !st.end ? <Icon name="check" size={12} /> : null}</span>
                        <span className="timeline-step-label">{st.label}</span>
                        <span className="timeline-step-date">{st.date ? formatDate(st.date) : st.end ? '' : 'Pending'}</span>
                    </li>
                );
            })}
        </ol>
    );
}

/** Annulation : confirmation en deux temps, puis POST /api/v1/account/orders/{id}/cancel. */
function CancelOrder({ order, onDone }) {
    const [confirming, setConfirming] = useState(false);
    const [sending, setSending] = useState(false);
    const [error, setError] = useState(null);

    async function cancel() {
        setSending(true);
        setError(null);
        try {
            await api(`/account/orders/${order.id}/cancel`, { method: 'POST' });
            onDone({ type: 'success', text: `Order ${order.number} has been cancelled.` });
        } catch (err) {
            setError(err.message);
            setSending(false);
            setConfirming(false);
        }
    }

    return (
        <div className="cancel-box">
            {error && <Alert type="error">{error}</Alert>}
            {confirming ? (
                <p>
                    Cancel order {order.number}? The items go back to stock.{' '}
                    <button type="button" className="button button-small button-danger" onClick={cancel} disabled={sending}>{sending ? 'Cancelling…' : 'Yes, cancel'}</button>{' '}
                    <button type="button" className="link-button" onClick={() => setConfirming(false)} disabled={sending}>Keep my order</button>
                </p>
            ) : (
                <p>
                    This order is not paid yet.{' '}
                    <button type="button" className="button button-small button-secondary" onClick={() => setConfirming(true)}>Cancel order</button>
                </p>
            )}
        </div>
    );
}

/** Ligne de commande, avec le formulaire de retour si elle est éligible. */
function OrderLine({ line, order, onReturned }) {
    const [open, setOpen] = useState(false);
    const ret = line.return;
    return (
        <Fragment>
            <tr>
                <td data-label="Product"><Link to={`/products/${line.slug}`} className="strong-link">{line.name}</Link></td>
                <td data-label="Size">{line.size}</td>
                <td data-label="Colour">{line.color}</td>
                <td data-label="Qty">{line.quantity}</td>
                <td data-label="Unit price" className="num">{line.unit_price.formatted}</td>
                <td data-label="Discount" className="num">{line.discount.amount > 0 ? `−${line.discount.formatted}` : '—'}</td>
                <td data-label="Net" className="num">{line.net.formatted}</td>
                <td data-label="Returned">{line.returned_quantity}</td>
                <td className="cell-action">
                    {ret.eligible
                        ? <button type="button" className="button button-small button-secondary" aria-expanded={open} onClick={() => setOpen((o) => !o)}>Return</button>
                        : order.status === 'delivered' && <span className="hint">{ret.reason}</span>}
                </td>
            </tr>
            {open && ret.eligible && (
                <tr className="return-row">
                    <td colSpan={9} className="return-cell">
                        <ReturnForm line={line} onDone={(text) => { setOpen(false); onReturned({ type: 'success', text }); }} />
                    </td>
                </tr>
            )}
        </Fragment>
    );
}

/** Demande de retour : quantité (1 à la quantité retournable) et motif obligatoire ; date limite affichée. */
function ReturnForm({ line, onDone }) {
    const max = line.return.returnable_quantity;
    const [quantity, setQuantity] = useState(1);
    const [reason, setReason] = useState('');
    const [errors, setErrors] = useState({});
    const [message, setMessage] = useState(null);
    const [sending, setSending] = useState(false);
    const prefix = `return-${line.order_item_id}`;

    async function submit(event) {
        event.preventDefault();
        setSending(true);
        setErrors({});
        setMessage(null);
        try {
            const created = await api('/account/returns', { method: 'POST', body: { order_item_id: line.order_item_id, quantity, reason } });
            onDone(`Return requested for ${created.quantity} × ${line.name}. Refund: ${created.refund.formatted} once the item is received.`);
        } catch (err) {
            setErrors(err.fields || {});
            setMessage(err.fields?.order_item_id ?? (err.status === 422 ? 'Please correct the highlighted fields.' : err.message));
            setSending(false);
        }
    }

    return (
        <form className="return-form" onSubmit={submit} noValidate>
            <p className="muted">Return possible until <strong>{formatDateTime(line.return.deadline)}</strong>. Shipping fees are not refunded.</p>
            <div className="form-row">
                <div className="field">
                    <label htmlFor={`${prefix}-qty`}>Quantity</label>
                    <select id={`${prefix}-qty`} className="input select" value={quantity} onChange={(e) => setQuantity(Number(e.target.value))}
                        aria-invalid={errors.quantity ? 'true' : undefined} aria-describedby={errors.quantity ? `${prefix}-qty-error` : undefined}>
                        {Array.from({ length: max }, (_, i) => i + 1).map((n) => <option key={n} value={n}>{n}</option>)}
                    </select>
                    {errors.quantity && <p className="field-error" id={`${prefix}-qty-error`}>{errors.quantity}</p>}
                </div>
                <div className="field">
                    <label htmlFor={`${prefix}-reason`}>Reason</label>
                    <select id={`${prefix}-reason`} className="input select" value={reason} onChange={(e) => setReason(e.target.value)} required
                        aria-invalid={errors.reason ? 'true' : undefined} aria-describedby={errors.reason ? `${prefix}-reason-error` : undefined}>
                        <option value="">Choose a reason</option>
                        {RETURN_REASONS.map(([value, label]) => <option key={value} value={value}>{label}</option>)}
                    </select>
                    {errors.reason && <p className="field-error" id={`${prefix}-reason-error`}>{errors.reason}</p>}
                </div>
            </div>
            {message && <Alert type="error">{message}</Alert>}
            <button type="submit" className="button button-small button-dark" disabled={sending}>{sending ? 'Sending…' : 'Request return'}</button>
        </form>
    );
}
