import { useCallback, useEffect, useState } from 'react';
import { Link } from 'react-router';
import { api } from '../api/client.js';
import Alert from '../components/Alert.jsx';
import ProductImage from '../components/ProductImage.jsx';
import { useAuth } from '../auth/AuthContext.jsx';
import { usePageTitle } from '../hooks/usePageTitle.js';
import { useShop } from '../shop/ShopContext.jsx';

/**
 * Panier. Toutes les règles (stock, quantités, code promo, livraison, total) sont appliquées par PHP :
 * chaque action renvoie le récapitulatif complet, que la page affiche tel quel.
 */
export default function CartPage() {
    usePageTitle('Cart');
    const { currency, setCartCount } = useShop();
    const [cart, setCart] = useState(null);
    const [loadError, setLoadError] = useState(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState(null);

    const show = useCallback((summary) => {
        setCart(summary);
        setCartCount(summary.item_count);
    }, [setCartCount]);

    // Premier affichage et changement de devise : prix relus dans la nouvelle devise
    useEffect(() => {
        let active = true;
        api('/cart')
            .then((summary) => active && show(summary))
            .catch((e) => active && setLoadError(e));
        return () => {
            active = false;
        };
    }, [currency, show]);

    /** Action sur le panier ; renvoie l'erreur éventuelle (pour le champ du code promo). */
    const run = useCallback(async (path, options) => {
        setBusy(true);
        setError(null);
        try {
            show(await api(path, options));
            return null;
        } catch (e) {
            if (e.status === 404) {
                api('/cart').then(show).catch(() => {}); // ligne déjà retirée (autre onglet)
            }
            setError(e);
            return e;
        } finally {
            setBusy(false);
        }
    }, [show]);

    if (loadError) {
        return <Alert type="error">{loadError.message}</Alert>;
    }
    if (!cart) {
        return <p className="muted">Loading cart…</p>;
    }

    const empty = cart.lines.length === 0;
    return (
        <section className="cart-page">
            <h1>Your cart</h1>

            {cart.warnings.length > 0 && (
                <div className="flash flash-info" role="status">
                    <ul className="warnings">
                        {cart.warnings.map((w) => <li key={w}>{w}</li>)}
                    </ul>
                </div>
            )}
            {error && error.status !== 422 && <Alert type="error">{error.message}</Alert>}
            {error?.status === 422 && !error.fields?.code && (
                <Alert type="error">{Object.values(error.fields)[0] ?? error.message}</Alert>
            )}

            {empty ? (
                <div className="empty-state">
                    <p><strong>Your cart is empty.</strong></p>
                    <Link className="button" to="/shop">Continue shopping</Link>
                </div>
            ) : (
                <div className="cart-layout">
                    <div>
                        <ul className="cart-lines">
                            {cart.lines.map((line) => (
                                <CartLine
                                    key={line.variant_id}
                                    line={line}
                                    max={cart.limits.max_quantity}
                                    busy={busy}
                                    onQuantity={(quantity) => run(`/cart/items/${line.variant_id}`, { method: 'PUT', body: { quantity } })}
                                    onRemove={() => run(`/cart/items/${line.variant_id}`, { method: 'DELETE' })}
                                />
                            ))}
                        </ul>
                        <button type="button" className="link-button" disabled={busy} onClick={() => run('/cart', { method: 'DELETE' })}>
                            Clear cart
                        </button>
                    </div>

                    <aside className="cart-summary panel" aria-label="Order summary">
                        <h2>Summary</h2>
                        <CouponForm coupon={cart.coupon} busy={busy} run={run} />
                        <Summary cart={cart} />
                        {/* Connexion obligatoire : un visiteur passe par /login?next=/checkout */}
                        <Link className="button button-block" to="/checkout">Checkout</Link>
                        <p className="hint">The final amount is calculated in the currency of your delivery country.</p>
                    </aside>
                </div>
            )}
        </section>
    );
}

function CartLine({ line, max, busy, onQuantity, onRemove }) {
    return (
        <li className="cart-line">
            <Link to={`/products/${line.slug}`} className="cart-line-image" tabIndex={-1} aria-hidden="true">
                <ProductImage name={line.name} imageUrl={line.image_url} />
            </Link>
            <div className="cart-line-info">
                <Link to={`/products/${line.slug}`}><strong>{line.name}</strong></Link>
                <p className="muted">{line.color} · {line.size} · {line.unit_price.formatted}</p>
                <button type="button" className="link-button" disabled={busy} onClick={onRemove}>Remove</button>
            </div>
            <div className="qty" role="group" aria-label={`Quantity of ${line.name}`}>
                <button type="button" disabled={busy || line.quantity <= 1} onClick={() => onQuantity(line.quantity - 1)} aria-label="Decrease quantity">−</button>
                <span aria-live="polite">{line.quantity}</span>
                <button type="button" disabled={busy || line.quantity >= max} onClick={() => onQuantity(line.quantity + 1)} aria-label="Increase quantity">+</button>
            </div>
            <p className="cart-line-total">{line.line_total.formatted}</p>
        </li>
    );
}

function CouponForm({ coupon, busy, run }) {
    const [code, setCode] = useState('');
    const [fieldError, setFieldError] = useState(null);

    async function submit(event) {
        event.preventDefault();
        setFieldError(null);
        const e = await run('/cart/coupon', { method: 'POST', body: { code } });
        if (e === null) {
            setCode('');
        } else if (e.fields?.code) {
            setFieldError(e.fields.code);
        }
    }

    if (coupon) {
        return (
            <p className="coupon-applied">
                Code <strong>{coupon.code}</strong> applied (−{coupon.percent}%){' '}
                <button type="button" className="link-button" disabled={busy} onClick={() => run('/cart/coupon', { method: 'DELETE' })}>
                    Remove
                </button>
            </p>
        );
    }
    return (
        <form className="coupon-form" onSubmit={submit} noValidate>
            <label htmlFor="coupon-code">Promo code</label>
            <div className="coupon-row">
                <input
                    id="coupon-code" name="code" value={code} maxLength={40} autoComplete="off"
                    onChange={(e) => setCode(e.target.value)}
                    aria-invalid={fieldError ? 'true' : undefined}
                    aria-describedby={fieldError ? 'coupon-error' : undefined}
                />
                <button type="submit" className="button button-small" disabled={busy}>Apply</button>
            </div>
            {fieldError && <p id="coupon-error" className="field-error">{fieldError}</p>}
        </form>
    );
}

function Summary({ cart }) {
    const { user } = useAuth();
    const { shipping } = cart;
    return (
        <dl className="summary">
            <dt>Subtotal ({cart.item_count} {cart.item_count === 1 ? 'item' : 'items'})</dt>
            <dd>{cart.subtotal.formatted}</dd>

            {cart.coupon && (
                <>
                    <dt>Discount ({cart.coupon.code})</dt>
                    <dd>−{cart.discount.formatted}</dd>
                </>
            )}

            {shipping.status === 'estimated' ? (
                <>
                    <dt>Estimated shipping{user?.country_name ? ` to ${user.country_name}` : ''}</dt>
                    <dd>{shipping.free ? 'Free' : shipping.fee.formatted}</dd>
                    {!shipping.free && (
                        <dd className="summary-note">Add {shipping.remaining.formatted} more for free shipping.</dd>
                    )}
                </>
            ) : (
                <>
                    <dt>Shipping</dt>
                    <dd className="muted">Calculated at checkout</dd>
                </>
            )}

            <dt className="summary-total">{cart.total_includes_shipping ? 'Estimated total' : 'Total (excl. shipping)'}</dt>
            <dd className="summary-total">{cart.total.formatted}</dd>
        </dl>
    );
}
