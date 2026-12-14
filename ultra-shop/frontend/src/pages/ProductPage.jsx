import { useState } from 'react';
import { Link, useParams } from 'react-router';
import { api } from '../api/client.js';
import Alert from '../components/Alert.jsx';
import { ProductGrid } from '../components/ProductCard.jsx';
import ProductImage from '../components/ProductImage.jsx';
import ReviewForm from '../components/ReviewForm.jsx';
import Button from '../components/ui/Button.jsx';
import Icon from '../components/ui/Icon.jsx';
import PriceTag from '../components/ui/PriceTag.jsx';
import { ColorSwatches, QuantityStepper, RatingStars, SizeSelector } from '../components/ui/Selectors.jsx';
import { Breadcrumbs, ErrorState, Skeleton, SkeletonText } from '../components/ui/States.jsx';
import { useApi } from '../hooks/useApi.js';
import { usePageTitle } from '../hooks/usePageTitle.js';
import { useShop } from '../shop/ShopContext.jsx';
import { formatDate } from '../utils/format.js';
import NotFoundPage from './NotFoundPage.jsx';

const MAX_QUANTITY = 10;

/**
 * Fiche produit : coloris puis taille (tailles en rupture grisées), disponibilité sans stock exact, avis, produits liés.
 */
export default function ProductPage() {
    const { slug } = useParams();
    const { currency } = useShop();
    const { data: product, error, loading } = useApi(`/products/${encodeURIComponent(slug)}?currency=${currency}`, { keepPrevious: true });
    usePageTitle(product?.name ?? 'Product');

    if (error?.status === 404) {
        return <NotFoundPage />;
    }
    if (error) {
        return <ErrorState title="This product could not be loaded" message={error.message} home />;
    }
    if (!product || (loading && product.slug !== slug)) {
        return <ProductSkeleton />;
    }
    // key : nouveau produit -> choix de coloris et de taille remis à zéro
    return <ProductDetail key={product.id} product={product} />;
}

function ProductSkeleton() {
    return (
        <div className="product-page" aria-busy="true">
            <Skeleton width="14rem" height="0.8rem" />
            <div className="product-layout">
                <div className="product-media"><Skeleton className="visual" height="auto" /></div>
                <div className="product-info">
                    <Skeleton width="40%" height="0.75rem" />
                    <Skeleton width="85%" height="2.5rem" style={{ margin: '1rem 0' }} />
                    <Skeleton width="25%" height="1.25rem" />
                    <div style={{ marginTop: '2rem' }}><SkeletonText lines={4} /></div>
                </div>
            </div>
            <p className="visually-hidden" role="status">Loading product…</p>
        </div>
    );
}

function ProductDetail({ product }) {
    const firstColor = product.colors.find((c) => c.available) ?? product.colors[0];
    const [color, setColor] = useState(firstColor?.color ?? null);
    const [variantId, setVariantId] = useState(null);
    const [quantity, setQuantity] = useState(1);
    const [adding, setAdding] = useState(false);
    const [result, setResult] = useState(null); // { type, text, warnings }
    const { setCartCount, openCart, freeShippingFrom } = useShop();

    const selectedColor = product.colors.find((c) => c.color === color) ?? null;
    const selectedSize = selectedColor?.sizes.find((s) => s.variant_id === variantId) ?? null;

    let availability = 'In stock';
    if (!product.available) availability = 'Sold out';
    else if (selectedSize) availability = selectedSize.low_stock ? 'Low stock' : 'In stock';
    else if (selectedColor && !selectedColor.available) availability = 'Sold out in this colour';
    const availabilityTone = availability === 'In stock' ? 'ok' : availability === 'Low stock' ? 'low' : 'out';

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
            openCart();
        } catch (e) {
            setResult({ type: 'error', text: Object.values(e.fields ?? {})[0] ?? e.message });
        } finally {
            setAdding(false);
        }
    }

    const crumbs = [
        { to: '/shop', label: 'Shop' },
        { to: `/shop?category=${product.category.slug}`, label: product.category.name },
        { label: product.name },
    ];

    return (
        <article className="product-page">
            <Breadcrumbs items={crumbs} />

            <div className="product-layout">
                <div className="product-media">
                    <ProductImage
                        name={product.name} slug={product.slug} imageUrl={product.image_url}
                        color={color} caption={color} size="large" priority
                    />
                </div>

                <div className="product-info">
                    <p className="eyebrow">
                        <Link to={`/shop?collection=${product.collection.id}`}>{product.collection.name}</Link>
                        <span aria-hidden="true"> · </span>{product.category.name}
                    </p>
                    <h1>{product.name}</h1>
                    <div className="product-meta">
                        <PriceTag price={product.price} size="xl" />
                        {product.rating.count > 0 ? (
                            <a className="product-rating" href="#reviews">
                                <RatingStars value={product.rating.average} size="sm" />
                                <span>{product.rating.average.toFixed(1)} · {product.rating.count} {product.rating.count === 1 ? 'review' : 'reviews'}</span>
                            </a>
                        ) : (
                            <span className="product-rating muted">No reviews yet</span>
                        )}
                    </div>

                    {/* Ajout au panier : POST /api/v1/cart/items (jeton CSRF dans l'en-tête) */}
                    <form className="buy-form" onSubmit={addToCart} noValidate>
                        <ColorSwatches colors={product.colors} value={color} onChange={chooseColor} />
                        <SizeSelector
                            sizes={selectedColor?.sizes || []} value={variantId}
                            onChange={(id) => { setVariantId(id); setResult(null); }}
                            describedBy="size-help"
                        />
                        <p id="size-help" className="size-help hint">Crossed-out sizes are sold out. A dot marks the last pieces.</p>

                        <p className={`availability availability-${availabilityTone}${product.available ? '' : ' is-out'}`} aria-live="polite">
                            {availability}
                        </p>

                        <div className="buy-row">
                            <QuantityStepper
                                value={quantity} min={1} max={MAX_QUANTITY} onChange={setQuantity}
                                disabled={!product.available} className="buy-qty"
                            />
                            <Button type="submit" size="lg" block disabled={!product.available} loading={adding}>
                                {adding ? 'Adding…' : 'Add to cart'}
                            </Button>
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

                    <ul className="product-perks">
                        <li><Icon name="truck" size={18} /> {freeShippingFrom ? <>Free delivery from <PriceTag price={freeShippingFrom} /></> : 'Delivery to five countries'}</li>
                        <li><Icon name="check" size={18} /> Returns within 30 days of delivery</li>
                    </ul>

                    <div className="product-details">
                        {product.description && (
                            <section>
                                <h2 className="product-details-title">Description</h2>
                                <p>{product.description}</p>
                            </section>
                        )}
                        {product.material && (
                            <section>
                                <h2 className="product-details-title">Material</h2>
                                <p>{product.material}</p>
                            </section>
                        )}
                    </div>
                </div>
            </div>

            <Reviews product={product} />

            {product.related.length > 0 && (
                <section className="section related" aria-labelledby="related-title">
                    <div className="section-head"><h2 id="related-title">You may also like</h2></div>
                    <ProductGrid products={product.related} />
                </section>
            )}
        </article>
    );
}

/** Avis : moyenne, répartition par note (API), avis du client connecté, derniers avis. */
function Reviews({ product }) {
    const { rating, reviews } = product;
    const distribution = rating.distribution ?? [];
    const max = Math.max(1, ...distribution.map((d) => d.count));
    return (
        <section id="reviews" className="section reviews-section" aria-labelledby="reviews-title" tabIndex={-1}>
            <div className="section-head"><h2 id="reviews-title">Reviews</h2></div>
            <div className="reviews-layout">
                <div className="reviews-summary">
                    {rating.count > 0 ? (
                        <>
                            <p className="reviews-average"><span className="reviews-average-value">{rating.average.toFixed(1)}</span><span className="muted"> / 5</span></p>
                            <RatingStars value={rating.average} size="lg" />
                            <p className="muted small">Based on {rating.count} {rating.count === 1 ? 'review' : 'reviews'}</p>
                            {distribution.length > 0 && (
                                <dl className="reviews-bars">
                                    {distribution.map((d) => (
                                        <div key={d.rating} className="reviews-bar-row">
                                            <dt>{d.rating} <span className="visually-hidden">{d.rating === 1 ? 'star' : 'stars'}</span><span aria-hidden="true">★</span></dt>
                                            <dd>
                                                <span className="reviews-bar" aria-hidden="true"><span style={{ width: `${(d.count / max) * 100}%` }} /></span>
                                                <span className="tabular">{d.count}</span>
                                            </dd>
                                        </div>
                                    ))}
                                </dl>
                            )}
                        </>
                    ) : (
                        <p className="muted">No reviews yet. Customers who received this item can rate it from their account.</p>
                    )}
                </div>

                <div className="reviews-main">
                    {/* Client connecté ayant reçu ce produit : son avis (pré-rempli s'il existe) */}
                    {product.my_review?.can_review && (
                        <div className="my-review card">
                            <ReviewForm productId={product.id} review={product.my_review.review} />
                        </div>
                    )}
                    {reviews.length === 0 && rating.count > 0 && <p className="muted">No written reviews yet.</p>}
                    <ul className="reviews">
                        {reviews.map((r, i) => (
                            <li key={i} className="review">
                                <div className="review-head">
                                    <RatingStars value={r.rating} size="sm" />
                                    <strong>{r.author}</strong>
                                    <span className="muted small">{formatDate(r.created_at)}</span>
                                </div>
                                {r.comment && <p className="review-comment">{r.comment}</p>}
                            </li>
                        ))}
                    </ul>
                    {rating.count > reviews.length && <p className="muted small">Showing the {reviews.length} most recent reviews.</p>}
                </div>
            </div>
        </section>
    );
}
