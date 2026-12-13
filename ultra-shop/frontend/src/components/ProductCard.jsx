import { Link } from 'react-router';
import ProductImage from './ProductImage.jsx';

/** Carte produit : image ou initiales, nom, catégorie, prix (formaté par PHP), pastille Sold out. */
export default function ProductCard({ product }) {
    return (
        <article className="product-card">
            <Link to={`/products/${product.slug}`} className="product-card-link">
                <div className="product-card-media">
                    <ProductImage name={product.name} imageUrl={product.image_url} />
                    {!product.in_stock && <span className="badge badge-soldout">Sold out</span>}
                </div>
                <h3 className="product-card-name">{product.name}</h3>
            </Link>
            <p className="product-card-meta">
                <span className="muted">{product.category.name}</span>
                <span className="product-card-price">{product.price.formatted}</span>
            </p>
        </article>
    );
}

export function ProductGrid({ products }) {
    return (
        <div className="product-grid">
            {products.map((product) => (
                <ProductCard key={product.id} product={product} />
            ))}
        </div>
    );
}
