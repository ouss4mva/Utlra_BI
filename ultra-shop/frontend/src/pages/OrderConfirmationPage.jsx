import { Link, useParams } from 'react-router';
import ProductImage from '../components/ProductImage.jsx';
import { StatusPill } from '../components/ui/Badge.jsx';
import { ButtonLink } from '../components/ui/Button.jsx';
import Icon from '../components/ui/Icon.jsx';
import { ErrorState, Skeleton, SkeletonText } from '../components/ui/States.jsx';
import { useApi } from '../hooks/useApi.js';
import { usePageTitle } from '../hooks/usePageTitle.js';
import { formatDateTime } from '../utils/format.js';
import NotFoundPage from './NotFoundPage.jsx';

const METHOD_LABELS = { card: 'Card', paypal: 'PayPal', bank_transfer: 'Bank transfer', cash_on_delivery: 'Cash on delivery' };

/** Étapes suivantes selon le statut et le mode de paiement (texte seulement, aucune règle). */
function nextSteps(order) {
    if (order.status === 'cancelled') {
        return ['Nothing was charged, or the payment will be refunded.', 'The items are back in stock for everyone.'];
    }
    const steps = [];
    if (order.status === 'pending' && order.payment?.method === 'bank_transfer') {
        steps.push(`Send your transfer of ${order.total.formatted} with the reference ${order.number}.`);
    }
    if (order.status === 'pending' && order.payment?.method === 'cash_on_delivery') {
        steps.push(`Keep ${order.total.formatted} ready for the courier.`);
    }
    if (order.status === 'delivered') {
        steps.push('Not the right fit? You can return items within 30 days of delivery from your account.');
        steps.push('Rate the pieces you received to help other customers.');
        return steps;
    }
    if (order.status !== 'shipped') {
        steps.push('We prepare your parcel and hand it to the carrier.');
    }
    steps.push('Follow the shipment and its tracking number from your account.');
    steps.push('Changed your mind? You can return items within 30 days of delivery.');
    return steps;
}

/** Confirmation de commande (propriétaire seulement : une commande d'un autre client répond 404). */
export default function OrderConfirmationPage() {
    const { id } = useParams();
    const { data: order, error, loading } = useApi(/^\d{1,9}$/.test(id) ? `/orders/${id}` : null);
    usePageTitle(order ? `Order ${order.number}` : 'Order');

    if (!/^\d{1,9}$/.test(id) || error?.status === 404) {
        return <NotFoundPage />;
    }
    if (error) {
        return <ErrorState title="This order could not be loaded" message={error.message} home />;
    }
    if (loading || !order) {
        return (
            <section className="confirmation-page" aria-busy="true">
                <Skeleton width="10rem" height="0.8rem" />
                <Skeleton width="70%" height="3rem" style={{ margin: '1rem 0 2rem' }} />
                <SkeletonText lines={4} />
                <p className="visually-hidden" role="status">Loading order…</p>
            </section>
        );
    }

    const pending = order.status === 'pending';
    const cancelled = order.status === 'cancelled';
    return (
        <section className="confirmation-page">
            <header className="confirmation-head">
                {!cancelled && <span className="confirmation-mark" aria-hidden="true"><Icon name="check" size={28} /></span>}
                <p className="eyebrow">Order {order.number}</p>
                <h1>{cancelled ? 'Order cancelled' : 'Thank you for your order'}</h1>
                {pending && order.payment?.method === 'bank_transfer' && (
                    <p className="lead">Your order is reserved. It will be prepared once your bank transfer of {order.total.formatted} is received; please use {order.number} as the reference.</p>
                )}
                {pending && order.payment?.method === 'cash_on_delivery' && (
                    <p className="lead">You will pay {order.total.formatted} on delivery.</p>
                )}
                {order.status === 'paid' && <p className="lead">Your payment is confirmed. Here is what happens next.</p>}
                {(order.status === 'shipped' || order.status === 'delivered') && <p className="lead">Your order is {order.status === 'shipped' ? 'on its way' : 'delivered'}. Thank you for shopping with Ultra.</p>}
            </header>

            <div className="summary-layout confirmation-layout">
                <div className="confirmation-main">
                    <dl className="order-facts">
                        <div><dt>Order status</dt><dd><StatusPill status={order.status} /></dd></div>
                        <div>
                            <dt>Payment</dt>
                            <dd>
                                {METHOD_LABELS[order.payment?.method] ?? '—'} · <StatusPill status={order.payment?.status} kind="payment" />
                                {order.payment?.paid_at && <span className="muted small"> ({formatDateTime(order.payment.paid_at)})</span>}
                            </dd>
                        </div>
                        <div><dt>Delivery address</dt><dd>{order.address.line}, {order.address.postal_code} {order.address.city}, {order.address.country}</dd></div>
                        <div><dt>Ordered on</dt><dd>{formatDateTime(order.ordered_at)}</dd></div>
                    </dl>

                    <section className="next-steps" aria-labelledby="next-steps-title">
                        <h2 id="next-steps-title">Next steps</h2>
                        <ol className="next-steps-list">
                            {nextSteps(order).map((step) => <li key={step}>{step}</li>)}
                        </ol>
                    </section>

                    <div className="confirmation-actions">
                        <ButtonLink to={`/account/orders/${order.id}`} variant="dark">View this order in your account</ButtonLink>
                        <Link className="button button-link" to="/shop">Continue shopping</Link>
                    </div>
                </div>

                <aside className="summary-card" aria-labelledby="items-title">
                    <h2 id="items-title" className="summary-title">Items</h2>
                    <ul className="checkout-lines checkout-lines-media">
                        {order.lines.map((l) => (
                            <li key={l.variant_id}>
                                <span className="checkout-line-thumb" aria-hidden="true">
                                    <ProductImage name={l.name} slug={l.slug} color={l.color} size="thumb" />
                                </span>
                                <span className="checkout-line-name">
                                    <Link to={`/products/${l.slug}`}>{l.name}</Link>
                                    <span className="muted small"> {l.quantity} × {l.unit_price.formatted} · {l.color}, {l.size}</span>
                                </span>
                                <span className="tabular">{l.line_total.formatted}</span>
                            </li>
                        ))}
                    </ul>
                    <dl className="summary">
                        <dt>Subtotal</dt><dd>{order.subtotal.formatted}</dd>
                        {order.discount.amount > 0 && (<><dt>Discount{order.coupon ? ` (${order.coupon})` : ''}</dt><dd className="summary-discount">−{order.discount.formatted}</dd></>)}
                        <dt>Shipping</dt><dd>{order.shipping_fee.amount === 0 ? 'Free' : order.shipping_fee.formatted}</dd>
                        <dt className="summary-total">Total ({order.currency})</dt><dd className="summary-total">{order.total.formatted}</dd>
                    </dl>
                </aside>
            </div>
        </section>
    );
}
