import { useCallback, useEffect, useState } from 'react';
import { Link, useLocation } from 'react-router';
import { api } from '../api/client.js';
import { useShop } from '../shop/ShopContext.jsx';
import ProductImage from './ProductImage.jsx';
import { ButtonLink } from './ui/Button.jsx';
import { Drawer } from './ui/Overlays.jsx';
import PriceTag from './ui/PriceTag.jsx';
import { EmptyState, Skeleton } from './ui/States.jsx';
import Alert from './Alert.jsx';

/**
 * Panier rapide (tiroir à droite) : lignes, sous-total et total calculés par PHP (GET /api/v1/cart).
 * On peut retirer une ligne ; les quantités et le code promo se changent sur la page /cart.
 */
export default function CartDrawer() {
    const { cartOpen, closeCart, setCartCount, currency } = useShop();
    const [cart, setCart] = useState(null);
    const [error, setError] = useState(null);
    const [busy, setBusy] = useState(false);
    const location = useLocation();

    // Une navigation (lien du tiroir) le referme
    useEffect(() => closeCart(), [location.pathname, closeCart]);

    const show = useCallback((summary) => {
        setCart(summary);
        setCartCount(summary.item_count);
    }, [setCartCount]);

    useEffect(() => {
        if (!cartOpen) return undefined;
        let active = true;
        setError(null);
        api('/cart').then((s) => active && show(s)).catch((e) => active && setError(e.message));
        return () => {
            active = false;
        };
    }, [cartOpen, currency, show]);

    async function remove(variantId) {
        setBusy(true);
        try {
            show(await api(`/cart/items/${variantId}`, { method: 'DELETE' }));
        } catch (e) {
            setError(e.message);
            api('/cart').then(show).catch(() => {});
        } finally {
            setBusy(false);
        }
    }

    const empty = cart && cart.lines.length === 0;
    const footer = cart && !empty ? (
        <>
            <dl className="mini-summary">
                <dt>Subtotal</dt><dd><PriceTag price={cart.subtotal} /></dd>
                {cart.coupon && (<><dt>Discount ({cart.coupon.code})</dt><dd><PriceTag price={cart.discount} prefix="−" /></dd></>)}
                <dt className="mini-total">{cart.total_includes_shipping ? 'Estimated total' : 'Total (excl. shipping)'}</dt>
                <dd className="mini-total"><PriceTag price={cart.total} /></dd>
            </dl>
            {cart.shipping.status === 'estimated' && (
                <p className="mini-shipping">
                    {cart.shipping.free ? 'Your order ships free.' : <>Add <strong>{cart.shipping.remaining.formatted}</strong> more for free delivery.</>}
                </p>
            )}
            <ButtonLink to="/checkout" variant="primary" block>Checkout</ButtonLink>
            <ButtonLink to="/cart" variant="secondary" block>View cart</ButtonLink>
        </>
    ) : null;

    return (
        <Drawer open={cartOpen} onClose={closeCart} title={cart ? `Your cart (${cart.item_count})` : 'Your cart'} footer={footer} className="cart-drawer">
            {error && <Alert type="error">{error}</Alert>}
            {!cart && !error && (
                <div aria-busy="true" className="mini-lines">
                    <span className="visually-hidden" role="status">Loading your cart…</span>
                    {[0, 1].map((i) => <div key={i} className="mini-line"><Skeleton width="4.5rem" height="5.625rem" /><Skeleton width="60%" /></div>)}
                </div>
            )}
            {empty && (
                <EmptyState title="Your cart is empty" action={<ButtonLink to="/shop" variant="secondary">Continue shopping</ButtonLink>}>
                    <p>Pieces you add appear here.</p>
                </EmptyState>
            )}
            {cart && !empty && (
                <>
                    {cart.warnings.length > 0 && <Alert type="warning"><ul className="warnings">{cart.warnings.map((w) => <li key={w}>{w}</li>)}</ul></Alert>}
                    <ul className="mini-lines">
                        {cart.lines.map((line) => (
                            <li key={line.variant_id} className="mini-line">
                                <Link to={`/products/${line.slug}`} className="mini-line-image" tabIndex={-1} aria-hidden="true">
                                    <ProductImage name={line.name} slug={line.slug} imageUrl={line.image_url} color={line.color} size="thumb" />
                                </Link>
                                <div className="mini-line-info">
                                    <Link to={`/products/${line.slug}`} className="mini-line-name">{line.name}</Link>
                                    <p className="mini-line-meta">{line.color} · {line.size} · Qty {line.quantity}</p>
                                    <button type="button" className="link-button small" disabled={busy} onClick={() => remove(line.variant_id)} aria-label={`Remove ${line.name} (${line.color}, ${line.size})`}>
                                        Remove
                                    </button>
                                </div>
                                <PriceTag price={line.line_total} size="sm" className="mini-line-total" />
                            </li>
                        ))}
                    </ul>
                </>
            )}
        </Drawer>
    );
}
