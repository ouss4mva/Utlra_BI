import { Link, useParams } from 'react-router';
import Alert from '../components/Alert.jsx';
import { useApi } from '../hooks/useApi.js';
import { usePageTitle } from '../hooks/usePageTitle.js';
import { formatDateTime } from '../utils/format.js';
import NotFoundPage from './NotFoundPage.jsx';

const STATUS_LABELS = {
    pending: 'Pending', paid: 'Paid', shipped: 'Shipped', delivered: 'Delivered', cancelled: 'Cancelled',
    failed: 'Failed', refunded: 'Refunded',
};
const METHOD_LABELS = { card: 'Card', paypal: 'PayPal', bank_transfer: 'Bank transfer', cash_on_delivery: 'Cash on delivery' };

/** Confirmation de commande (propriétaire seulement : une commande d'un autre client répond 404). */
export default function OrderConfirmationPage() {
    const { id } = useParams();
    const { data: order, error, loading } = useApi(/^\d{1,9}$/.test(id) ? `/orders/${id}` : null);
    usePageTitle(order ? `Order ${order.number}` : 'Order');

    if (!/^\d{1,9}$/.test(id) || error?.status === 404) {
        return <NotFoundPage />;
    }
    if (error) {
        return <Alert type="error">{error.message}</Alert>;
    }
    if (loading || !order) {
        return <p className="muted">Loading order…</p>;
    }

    const pending = order.status === 'pending';
    return (
        <section className="confirmation-page">
            <p className="eyebrow">Order {order.number}</p>
            <h1>{order.status === 'cancelled' ? 'Order cancelled' : 'Thank you for your order'}</h1>
            {pending && order.payment?.method === 'bank_transfer' && (
                <p className="lead">Your order is reserved. It will be prepared once your bank transfer of {order.total.formatted} is received; please use {order.number} as the reference.</p>
            )}
            {pending && order.payment?.method === 'cash_on_delivery' && (
                <p className="lead">You will pay {order.total.formatted} on delivery.</p>
            )}

            <dl className="order-facts">
                <dt>Order status</dt><dd className={`status status-${order.status}`}>{STATUS_LABELS[order.status] ?? order.status}</dd>
                <dt>Payment</dt>
                <dd>
                    {METHOD_LABELS[order.payment?.method] ?? '—'} · <span className={`status status-${order.payment?.status}`}>{STATUS_LABELS[order.payment?.status] ?? '—'}</span>
                    {order.payment?.paid_at && <span className="muted"> ({formatDateTime(order.payment.paid_at)})</span>}
                </dd>
                <dt>Delivery address</dt>
                <dd>{order.address.line}, {order.address.postal_code} {order.address.city}, {order.address.country}</dd>
                <dt>Ordered on</dt><dd>{formatDateTime(order.ordered_at)}</dd>
            </dl>

            <div className="panel">
                <h2>Items</h2>
                <ul className="checkout-lines">
                    {order.lines.map((l) => (
                        <li key={l.variant_id}>
                            <span>
                                {l.quantity} × <Link to={`/products/${l.slug}`}>{l.name}</Link> <span className="muted">({l.color}, {l.size}) · {l.unit_price.formatted}</span>
                            </span>
                            <span>{l.line_total.formatted}</span>
                        </li>
                    ))}
                </ul>
                <dl className="summary">
                    <dt>Subtotal</dt><dd>{order.subtotal.formatted}</dd>
                    {order.discount.amount > 0 && (<><dt>Discount{order.coupon ? ` (${order.coupon})` : ''}</dt><dd>−{order.discount.formatted}</dd></>)}
                    <dt>Shipping</dt><dd>{order.shipping_fee.amount === 0 ? 'Free' : order.shipping_fee.formatted}</dd>
                    <dt className="summary-total">Total ({order.currency})</dt><dd className="summary-total">{order.total.formatted}</dd>
                </dl>
            </div>
            <p><Link to={`/account/orders/${order.id}`}>View this order in your account</Link> · <Link to="/shop">Continue shopping</Link></p>
        </section>
    );
}
