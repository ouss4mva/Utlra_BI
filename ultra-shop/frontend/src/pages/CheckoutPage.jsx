import { useCallback, useEffect, useRef, useState } from 'react';
import { Link, useNavigate } from 'react-router';
import { api } from '../api/client.js';
import Alert from '../components/Alert.jsx';
import Field from '../components/Field.jsx';
import PayPalButtons from '../components/PayPalButtons.jsx';
import { useApi } from '../hooks/useApi.js';
import { usePageTitle } from '../hooks/usePageTitle.js';
import { useShop } from '../shop/ShopContext.jsx';

const METHOD_LABELS = {
    card: 'Card',
    paypal: 'PayPal',
    bank_transfer: 'Bank transfer',
    cash_on_delivery: 'Cash on delivery',
};
const ONLINE = ['card', 'paypal'];

/**
 * Passage de commande. PHP reste l'autorité : prix, stock, code promo, frais et total sont recalculés
 * à la validation (POST /api/v1/orders) ; le résumé affiché sert d'estimation et de montant attendu.
 */
export default function CheckoutPage() {
    usePageTitle('Checkout');
    const navigate = useNavigate();
    const { currency: cartCurrency, setCartCount } = useShop();
    const [setup, setSetup] = useState(null);
    const [loadError, setLoadError] = useState(null);
    const [nonce, setNonce] = useState('');
    const [quote, setQuote] = useState(null);
    const [quoting, setQuoting] = useState(false);
    const [form, setForm] = useState({
        address: '', postal_code: '', country: '', city_id: '', payment_method: 'card', simulation_result: 'approved',
    });
    const [errors, setErrors] = useState({});
    const [message, setMessage] = useState(null);
    const [placing, setPlacing] = useState(false);
    const [paypal, setPaypal] = useState(null);
    const quoteSeq = useRef(0);

    const countries = useApi('/countries');
    const cities = useApi(form.country ? `/countries/${encodeURIComponent(form.country)}/cities` : null);

    // Jeton à usage unique, valeurs par défaut (pays et ville du client), première estimation
    const start = useCallback(() => {
        api('/checkout')
            .then((data) => {
                setSetup(data);
                setNonce(data.nonce);
                setQuote(data.quote);
                setForm((f) => ({
                    ...f,
                    country: f.country || data.defaults.country || '',
                    city_id: f.city_id || (data.defaults.city_id ? String(data.defaults.city_id) : ''),
                }));
            })
            .catch(setLoadError);
    }, []);
    useEffect(start, [start]);

    /** Estimation dans la devise du pays de livraison (les réponses en retard sont ignorées). */
    const refreshQuote = useCallback((country) => {
        if (!country) {
            return;
        }
        const seq = ++quoteSeq.current;
        setQuoting(true);
        api(`/checkout/quote?country=${encodeURIComponent(country)}`)
            .then((q) => seq === quoteSeq.current && setQuote(q))
            .catch((e) => seq === quoteSeq.current && setMessage({ type: 'error', text: e.message }))
            .finally(() => seq === quoteSeq.current && setQuoting(false));
    }, []);

    function update(name, value) {
        setForm((f) => ({ ...f, [name]: value, ...(name === 'country' ? { city_id: '' } : {}) }));
        setErrors((e) => ({ ...e, [name]: undefined }));
        if (name === 'country') {
            refreshQuote(value);
        }
    }
    const bind = (name) => ({ name, value: form[name], onChange: (e) => update(name, e.target.value) });

    /** Suite donnée par l'API : confirmation, refus (panier gardé), ou fenêtre PayPal. */
    function follow(result) {
        if (result.next === 'confirmation') {
            setCartCount(0);
            navigate(`/orders/${result.order_id}/confirmation`, { replace: true });
            return;
        }
        if (result.next === 'paypal') {
            setPaypal(result);
            return;
        }
        setPaypal(null);
        setMessage({ type: 'error', text: result.message });
        if (result.nonce) {
            setNonce(result.nonce);
        }
        refreshQuote(form.country); // stock et code rendus : nouvelle estimation
    }

    async function placeOrder(event) {
        event.preventDefault();
        if (placing || !quote) {
            return;
        }
        setPlacing(true);
        setMessage(null);
        setErrors({});
        try {
            follow(await api('/orders', {
                method: 'POST',
                body: {
                    ...form,
                    city_id: form.city_id === '' ? '' : Number(form.city_id),
                    checkout_nonce: nonce,
                    expected_total: quote.total.amount,
                    expected_currency: quote.currency,
                },
            }));
        } catch (e) {
            const fields = e.fields || {};
            setErrors(fields);
            const first = fields.cart || fields.coupon || fields.expected_total || fields.checkout_nonce || fields.simulation_result;
            setMessage({ type: 'error', text: first || (e.status === 422 ? 'Please correct the highlighted fields.' : e.message) });
            if (fields.expected_total || fields.coupon || fields.cart) {
                refreshQuote(form.country); // reconfirmation sur les nouveaux montants
            }
            if (fields.checkout_nonce) {
                start();
            }
        } finally {
            setPlacing(false);
        }
    }

    if (loadError) {
        return <Alert type="error">{loadError.message}</Alert>;
    }
    if (!setup || !quote) {
        return <p className="muted">Loading checkout…</p>;
    }
    if (quote.lines.length === 0) {
        return (
            <section>
                <h1>Checkout</h1>
                <div className="empty-state">
                    <p><strong>Your cart is empty.</strong></p>
                    <Link className="button" to="/shop">Continue shopping</Link>
                </div>
            </section>
        );
    }

    const online = ONLINE.includes(form.payment_method);
    const blocked = quote.problems.length > 0;
    let cityPlaceholder = 'Select a city';
    if (!form.country) cityPlaceholder = 'Select a country first';
    else if (cities.loading) cityPlaceholder = 'Loading cities…';

    return (
        <section className="checkout-page">
            <h1>Checkout</h1>
            {message && <Alert type={message.type}>{message.text}</Alert>}

            <div className="cart-layout">
                <form className="form checkout-form" onSubmit={placeOrder} noValidate>
                    <input type="hidden" name="checkout_nonce" value={nonce} />
                    <input type="hidden" name="expected_total" value={quote.total.amount} />

                    <fieldset disabled={paypal !== null}>
                        <legend>Delivery address</legend>
                        <Field id="address" label="Address" error={errors.address}>
                            <input maxLength={255} required autoComplete="street-address" {...bind('address')} />
                        </Field>
                        <div className="form-row">
                            <Field id="postal_code" label="Postal code" error={errors.postal_code}>
                                <input maxLength={20} required autoComplete="postal-code" {...bind('postal_code')} />
                            </Field>
                            <Field id="country" label="Country" error={errors.country}>
                                <select required {...bind('country')}>
                                    <option value="">Select a country</option>
                                    {(countries.data || []).map((c) => (
                                        <option key={c.iso_code} value={c.iso_code}>{c.name}</option>
                                    ))}
                                </select>
                            </Field>
                            <Field id="city_id" label="City" error={errors.city_id}>
                                <select required disabled={!form.country || cities.loading} {...bind('city_id')}>
                                    <option value="">{cityPlaceholder}</option>
                                    {(cities.data || []).map((c) => (
                                        <option key={c.id} value={String(c.id)}>{c.name}</option>
                                    ))}
                                </select>
                            </Field>
                        </div>
                    </fieldset>

                    <fieldset disabled={paypal !== null}>
                        <legend>Payment</legend>
                        <div className="payment-methods" role="radiogroup" aria-label="Payment method">
                            {setup.payment.methods.map((m) => (
                                <label key={m} className={`chip${form.payment_method === m ? ' is-selected' : ''}`}>
                                    <input type="radio" name="payment_method" value={m} checked={form.payment_method === m} onChange={() => update('payment_method', m)} />
                                    {METHOD_LABELS[m] ?? m}
                                </label>
                            ))}
                        </div>
                        {errors.payment_method && <p className="field-error">{errors.payment_method}</p>}
                        {online && setup.payment.paypal_client_id && (
                            <p className="hint">You will pay in the PayPal window (sandbox). Visa and Mastercard test cards are accepted there; your card number never reaches Ultra.</p>
                        )}
                        {online && setup.payment.simulation && (
                            <Field id="simulation_result" label="Simulation result" hint="(demo: no card number is requested)" error={errors.simulation_result}>
                                <select {...bind('simulation_result')}>
                                    <option value="approved">Approved</option>
                                    <option value="declined">Declined</option>
                                </select>
                            </Field>
                        )}
                        {!online && <p className="hint">Your order stays pending until the payment is received.</p>}
                    </fieldset>

                    {paypal ? (
                        <div className="paypal-box">
                            <p>Order <strong>{paypal.number}</strong> is reserved. Complete the payment:</p>
                            <PayPalButtons
                                clientId={setup.payment.paypal_client_id}
                                paypal={paypal.paypal}
                                onApprove={() => api(`/orders/${paypal.order_id}/paypal/capture`, { method: 'POST', body: { paypal_order_id: paypal.paypal.order_id } }).then(follow)}
                                onCancel={() => api(`/orders/${paypal.order_id}/paypal/cancel`, { method: 'POST' }).then(follow)}
                            />
                        </div>
                    ) : (
                        <button type="submit" className="button button-block" disabled={placing || quoting || blocked}>
                            {placing ? 'Placing order…' : `Place order · ${quote.total.formatted}`}
                        </button>
                    )}
                </form>

                <aside className="cart-summary panel" aria-label="Order summary">
                    <h2>Order summary</h2>
                    {quote.currency !== cartCurrency && (
                        <p className="summary-note-box">
                            Your order is charged in <strong>{quote.currency}</strong>, the currency of {quote.country_name}.
                            Your cart was shown in {cartCurrency}.
                        </p>
                    )}
                    {blocked && (
                        <div className="flash flash-error" role="alert">
                            <ul className="warnings">{quote.problems.map((p) => <li key={p}>{p}</li>)}</ul>
                            <Link to="/cart">Back to cart</Link>
                        </div>
                    )}
                    <ul className="checkout-lines">
                        {quote.lines.map((l) => (
                            <li key={l.variant_id}>
                                <span>{l.quantity} × {l.name} <span className="muted">({l.color}, {l.size})</span></span>
                                <span>{l.line_total.formatted}</span>
                            </li>
                        ))}
                    </ul>
                    <dl className="summary" aria-busy={quoting}>
                        <dt>Subtotal</dt><dd>{quote.subtotal.formatted}</dd>
                        {quote.coupon && (<><dt>Discount ({quote.coupon.code}, −{quote.coupon.percent}%)</dt><dd>−{quote.discount.formatted}</dd></>)}
                        <dt>Shipping to {quote.country_name}</dt><dd>{quote.shipping.free ? 'Free' : quote.shipping.fee.formatted}</dd>
                        <dt className="summary-total">Total ({quote.currency})</dt><dd className="summary-total">{quote.total.formatted}</dd>
                    </dl>
                </aside>
            </div>
        </section>
    );
}
