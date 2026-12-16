import { Link } from 'react-router';
import ProductImage from './ProductImage.jsx';
import PriceTag from './ui/PriceTag.jsx';
import { Skeleton } from './ui/States.jsx';

/** Carte produit : visuel 4:5, nom, catégorie, prix (devise de l'API), pastille Sold out. */
export default function ProductCard({ product, priority = false }) {
    return (
        <article className="product-card">
            <Link to={`/products/${product.slug}`} className="product-card-link">
                <div className="product-card-media">
                    <ProductImage name={product.name} slug={product.slug} imageUrl={product.image_url} priority={priority} />
                    {!product.in_stock && <span className="badge badge-ink badge-soldout">Sold out</span>}
                </div>
                <div className="product-card-body">
                    <h3 className="product-card-name">{product.name}</h3>
                    <p className="product-card-meta">
                        <span className="product-card-category">{product.category.name}</span>
                        <PriceTag price={product.price} size="sm" className="product-card-price" />
                    </p>
                </div>
            </Link>
        </article>
    );
}

/** Grille de cartes. priorityCount : premières cartes chargées sans attendre (au-dessus de la ligne de flottaison). */
export function ProductGrid({ products, priorityCount = 0, className = '' }) {
    return (
        <div className={`product-grid ${className}`.trim()}>
            {products.map((product, i) => (
                <ProductCard key={product.id} product={product} priority={i < priorityCount} />
            ))}
        </div>
    );
}

/** Carte en attente (même gabarit, pas de décalage à l'arrivée des données). */
export function ProductCardSkeleton() {
    return (
        <div className="product-card is-skeleton" aria-hidden="true">
            <Skeleton className="skeleton-media" height="auto" />
            <div className="product-card-body">
                <Skeleton width="70%" />
                <Skeleton width="40%" />
            </div>
        </div>
    );
}

export function ProductGridSkeleton({ count = 8, className = '' }) {
    return (
        <div className={`product-grid ${className}`.trim()}>
            {Array.from({ length: count }, (_, i) => <ProductCardSkeleton key={i} />)}
        </div>
    );
}
