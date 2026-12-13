import { useState } from 'react';
import { Link, useParams } from 'react-router';
import { getCsrfToken } from '../api/client.js';
import { ProductGrid } from '../components/ProductCard.jsx';
import ProductImage from '../components/ProductImage.jsx';
import { useApi } from '../hooks/useApi.js';
import { usePageTitle } from '../hooks/usePageTitle.js';
import { useShop } from '../shop/ShopContext.jsx';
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

    const selectedColor = product.colors.find((c) => c.color === color) ?? null;
    const selectedSize = selectedColor?.sizes.find((s) => s.variant_id === variantId) ?? null;

    let availability = 'In stock';
    if (!product.available) availability = 'Sold out';
    else if (selectedSize) availability = selectedSize.low_stock ? 'Low stock' : 'In stock';
    else if (selectedColor && !selectedColor.available) availability = 'Sold out in this colour';

    function chooseColor(next) {
        setColor(next);
        setVariantId(null); // les tailles dépendent du coloris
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

                    {/* Formulaire d'ajout au panier : POST /cart/add (variant_id, quantity, jeton CSRF) */}
                    <form className="buy-form" method="post" action="#" onSubmit={(e) => e.preventDefault()}>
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
                                        onClick={() => setVariantId(s.variant_id)}
                                    >
                                        {s.size}
                                    </button>
                                ))}
                            </div>
                        </fieldset>

                        <p className={`availability${product.available ? '' : ' is-out'}`} aria-live="polite">
                            {availability}
                        </p>

                        <input type="hidden" name="_csrf" value={getCsrfToken()} />
                        <input type="hidden" name="variant_id" value={variantId ?? ''} />
                        <input type="hidden" name="quantity" value="1" />
                        {/* TODO prompt 4 : activer l'ajout au panier (taille et coloris obligatoires) */}
                        <button type="submit" className="button" disabled>Add to cart</button>
                        <p className="hint">Cart opening soon.</p>
                    </form>

                    {product.description && <p className="product-description">{product.description}</p>}
                    {product.material && <p className="muted">Material: {product.material}</p>}
                </div>
            </div>

            <section className="panel">
                <h2>Reviews</h2>
                {product.reviews.length === 0 && <p className="muted">No reviews yet.</p>}
                <ul className="reviews">
                    {product.reviews.map((r, i) => (
                        <li key={i}>
                            <p><span className="stars" aria-label={`${r.rating} out of 5`}>{stars(r.rating)}</span> <strong>{r.author}</strong> <span className="muted">· {r.created_at.slice(0, 10)}</span></p>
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
