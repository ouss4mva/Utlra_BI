import { useState } from 'react';
import { Link, useParams } from 'react-router';
import { api } from '../api/client.js';
import Alert from '../components/Alert.jsx';
import { ProductGrid } from '../components/ProductCard.jsx';
import ProductImage from '../components/ProductImage.jsx';
import ReviewForm from '../components/ReviewForm.jsx';
import { useApi } from '../hooks/useApi.js';
import { usePageTitle } from '../hooks/usePageTitle.js';
import { useShop } from '../shop/ShopContext.jsx';
import { formatDate } from '../utils/format.js';
import NotFoundPage from './NotFoundPage.jsx';

/** "★★★★☆" pour une note sur 5 */
function stars(rating) {
    const full = Math.round(rating);
    return '★'.repeat(full) + '☆'.repeat(5 - full);
}

/**
 * Fiche produit : coloris puis taille (tailles en rupture grisées), disponibilité sans stock exact, avis, produits liés.
 */
export default function ProductPage() {
    const { slug } = useParams();
    const { currency } = useShop();
    const { data: product, error, loading } = useApi(`/products/${encodeURIComponent(slug)}?currency=${currency}`);
    usePageTitle(product?.name ?? 'Product');

    if (error?.status === 404) {
        return <NotFoundPage />;
    }
    if (loading) {
        return <p className="muted">Loading product…</p>;
    }
    if (error) {
        return <div className="flash flash-error" role="alert">{error.message}</div>;
    }
    // key : nouveau produit -> choix de coloris et de taille remis à zéro
    return <ProductDetail key={product.id} product={product} />;
}

function ProductDetail({ product }) {
    const firstColor = product.colors.find((c) => c.available) ?? product.colors[0];
    const [color, setColor] = useState(firstColor?.color ?? null);
    const [variantId, setVariantId] = useState(null);
    const [quantity, setQuantity] = useState(1);
    const [adding, setAdding] = useState(false);
    const [result, setResult] = useState(null); // { type, text, warnings }
    const { setCartCount } = useShop();

    const selectedColor = product.colors.find((c) => c.color === color) ?? null;
    const selectedSize = selectedColor?.sizes.find((s) => s.variant_id === variantId) ?? null;

    let availability = 'In stock';
    if (!product.available) availability = 'Sold out';
    else if (selectedSize) availability = selectedSize.low_stock ? 'Low stock' : 'In stock';
    else if (selectedColor && !selectedColor.available) availability = 'Sold out in this colour';

    function chooseColor(next) {
        setColor(next);
        setVariantId(null); // les tailles dépendent du coloris
        setResult(null);
    }

    /** POST /api/v1/cart/items : PHP vérifie variante, prix, stock et quantité. */
    async function addToCart(event) {
        event.preventDefault();
        if (variantId === null) {
            setResult({ type: 'error', text: 'Please select a colour and a size.' });
            return;
        }
        setAdding(true);
        setResult(null);
        try {
            const cart = await api('/cart/items', { method: 'POST', body: { variant_id: variantId, quantity } });
            setCartCount(cart.item_count);
            setResult({ type: 'success', text: 'Added to your cart.', warnings: cart.warnings });
        } catch (e) {
            setResult({ type: 'error', text: Object.values(e.fields ?? {})[0] ?? e.message });
        } finally {
            setAdding(false);
        }
    }

    return (
        <article className="product-page">
            <nav className="breadcrumb" aria-label="Breadcrumb">
                <Link to="/shop">Shop</Link>
                <span aria-hidden="true">›</span>
                <Link to={`/shop?category=${product.category.slug}`}>{product.category.name}</Link>
                <span aria-hidden="true">›</span>
                <span aria-current="page">{product.name}</span>
            </nav>

            <div className="product-layout">
                <div className="product-media">
                    <ProductImage name={product.name} imageUrl={product.image_url} size="large" />
                </div>

                <div className="product-info">
                    <p className="eyebrow">{product.collection.name}</p>
                    <h1>{product.name}</h1>
                    <p className="product-price">{product.price.formatted}</p>
                    <p className="muted">
                        {product.rating.count > 0
                            ? <><span aria-hidden="true">{stars(product.rating.average)}</span> {product.rating.average} / 5 ({product.rating.count} {product.rating.count === 1 ? 'review' : 'reviews'})</>
                            : 'No reviews yet'}
                    </p>

                    {/* Ajout au panier : POST /api/v1/cart/items (jeton CSRF dans l'en-tête) */}
                    <form className="buy-form" onSubmit={addToCart} noValidate>
                        <fieldset className="option-group">
                            <legend>Colour: <strong>{color ?? '—'}</strong></legend>
                            <div className="chips">
                                {product.colors.map((c) => (
                                    <button
                                        key={c.color} type="button"
                                        className={`chip${c.color === color ? ' is-selected' : ''}${c.available ? '' : ' is-soldout'}`}
                                        aria-pressed={c.color === color}
                                        onClick={() => chooseColor(c.color)}
                                    >
                                        {c.color}
                                    </button>
                                ))}
                            </div>
                        </fieldset>

                        <fieldset className="option-group">
                            <legend>Size</legend>
                            <div className="chips">
                                {(selectedColor?.sizes || []).map((s) => (
                                    <button
                                        key={s.variant_id} type="button"
                                        className={`chip chip-size${s.variant_id === variantId ? ' is-selected' : ''}${s.available ? '' : ' is-soldout'}`}
                                        disabled={!s.available}
                                        aria-pressed={s.variant_id === variantId}
                                        title={s.available ? undefined : 'Sold out'}
                                        onClick={() => { setVariantId(s.variant_id); setResult(null); }}
                                    >
                                        {s.size}
                                    </button>
                                ))}
                            </div>
                        </fieldset>

                        <p className={`availability${product.available ? '' : ' is-out'}`} aria-live="polite">
                            {availability}
                        </p>

                        <div className="buy-row">
                            <label className="qty-select">
                                <span>Qty</span>
                                <select value={quantity} onChange={(e) => setQuantity(Number(e.target.value))} disabled={!product.available}>
                                    {Array.from({ length: 10 }, (_, i) => i + 1).map((n) => <option key={n} value={n}>{n}</option>)}
                                </select>
                            </label>
                            <button type="submit" className="button" disabled={!product.available || adding}>
                                {adding ? 'Adding…' : 'Add to cart'}
                            </button>
                        </div>
                        {result && (
                            <Alert type={result.type}>
                                {result.text}
                                {result.type === 'success' && <> <Link to="/cart">View cart</Link></>}
                                {result.warnings?.length > 0 && (
                                    <ul className="warnings">{result.warnings.map((w) => <li key={w}>{w}</li>)}</ul>
                                )}
                            </Alert>
                        )}
                    </form>

                    {product.description && <p className="product-description">{product.description}</p>}
                    {product.material && <p className="muted">Material: {product.material}</p>}
                </div>
            </div>

            <section className="panel">
                <h2>Reviews</h2>
                {/* Client connecté ayant reçu ce produit : son avis (pré-rempli s'il existe) */}
                {product.my_review?.can_review && (
                    <div className="my-review">
                        <ReviewForm productId={product.id} review={product.my_review.review} />
                    </div>
                )}
                {product.reviews.length === 0 && <p className="muted">No reviews yet.</p>}
                <ul className="reviews">
                    {product.reviews.map((r, i) => (
                        <li key={i}>
                            <p><span className="stars" aria-label={`${r.rating} out of 5`}>{stars(r.rating)}</span> <strong>{r.author}</strong> <span className="muted">· {formatDate(r.created_at)}</span></p>
                            {r.comment && <p>{r.comment}</p>}
                        </li>
                    ))}
                </ul>
            </section>

            {product.related.length > 0 && (
                <section className="related">
                    <h2>You may also like</h2>
                    <ProductGrid products={product.related} />
                </section>
            )}
        </article>
    );
}
