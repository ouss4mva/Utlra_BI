import { Link, useNavigate, useSearchParams } from 'react-router';
import { ProductGrid } from '../components/ProductCard.jsx';
import Pagination from '../components/Pagination.jsx';
import { useApi } from '../hooks/useApi.js';
import { usePageTitle } from '../hooks/usePageTitle.js';
import { useShop } from '../shop/ShopContext.jsx';

const FILTER_KEYS = ['q', 'category', 'collection', 'gender', 'size', 'color', 'min_price', 'max_price', 'sort', 'per_page'];
const GENDER_LABELS = { women: 'Women', men: 'Men', unisex: 'Unisex', kids: 'Kids' };
const SORT_LABELS = { newest: 'Newest', price_asc: 'Price: low to high', price_desc: 'Price: high to low' };

/**
 * Boutique. Les filtres sont un formulaire GET : l'URL les reflète (lien partageable, bouton Retour).
 * Les règles (valeurs autorisées, prix dans la devise affichée, pagination) sont appliquées par l'API.
 */
export default function ShopPage() {
    usePageTitle('Shop');
    const [searchParams] = useSearchParams();
    const navigate = useNavigate();
    const { currency } = useShop();

    const query = new URLSearchParams(searchParams);
    query.set('currency', currency);
    const products = useApi(`/products?${query.toString()}`);
    const filters = useApi('/catalog/filters');

    const value = (key) => searchParams.get(key) ?? '';
    const hasFilters = FILTER_KEYS.some((key) => searchParams.get(key));

    /** Soumission du formulaire : paramètres non vides seulement, retour à la page 1. */
    function handleSubmit(event) {
        event.preventDefault();
        const params = new URLSearchParams();
        for (const [key, val] of new FormData(event.currentTarget)) {
            if (typeof val === 'string' && val.trim() !== '') params.set(key, val.trim());
        }
        const qs = params.toString();
        navigate(qs ? `/shop?${qs}` : '/shop');
    }
    const submitOnChange = (event) => event.currentTarget.form.requestSubmit();

    const meta = products.meta;
    const f = filters.data;

    return (
        <section className="shop">
            <div className="shop-head">
                <h1>Shop</h1>
                {meta && <p className="muted" aria-live="polite">{meta.total} {meta.total === 1 ? 'product' : 'products'}</p>}
            </div>

            <div className="shop-layout">
                {/* key : le formulaire reprend les valeurs de l'URL après chaque navigation */}
                <form id="shop-filters" key={searchParams.toString()} className="filters" method="get" onSubmit={handleSubmit} aria-label="Filters">
                    <fieldset>
                        <legend>Category</legend>
                        <label className="radio"><input type="radio" name="category" value="" defaultChecked={!value('category')} onChange={submitOnChange} /> All</label>
                        {(f?.categories || []).map((family) => (
                            <div key={family.slug} className="filter-family">
                                <label className="radio"><input type="radio" name="category" value={family.slug} defaultChecked={value('category') === family.slug} onChange={submitOnChange} /> {family.name}</label>
                                {family.children.map((child) => (
                                    <label key={child.slug} className="radio radio-child">
                                        <input type="radio" name="category" value={child.slug} defaultChecked={value('category') === child.slug} onChange={submitOnChange} /> {child.name}
                                    </label>
                                ))}
                            </div>
                        ))}
                    </fieldset>

                    <label className="filter-field">Collection
                        <select name="collection" defaultValue={value('collection')} onChange={submitOnChange}>
                            <option value="">All collections</option>
                            {(f?.collections || []).map((c) => <option key={c.id} value={String(c.id)}>{c.name}</option>)}
                        </select>
                    </label>
                    <label className="filter-field">Gender
                        <select name="gender" defaultValue={value('gender')} onChange={submitOnChange}>
                            <option value="">All</option>
                            {(f?.genders || []).map((g) => <option key={g} value={g}>{GENDER_LABELS[g] || g}</option>)}
                        </select>
                    </label>
                    <label className="filter-field">Size
                        <select name="size" defaultValue={value('size')} onChange={submitOnChange}>
                            <option value="">All sizes</option>
                            {(f?.sizes || []).map((s) => <option key={s} value={s}>{s}</option>)}
                        </select>
                    </label>
                    <label className="filter-field">Colour
                        <select name="color" defaultValue={value('color')} onChange={submitOnChange}>
                            <option value="">All colours</option>
                            {(f?.colors || []).map((c) => <option key={c} value={c}>{c}</option>)}
                        </select>
                    </label>

                    <fieldset className="filter-price">
                        <legend>Price ({currency})</legend>
                        <label>Min <input type="number" name="min_price" min="0" step="0.01" inputMode="decimal" defaultValue={value('min_price')} /></label>
                        <label>Max <input type="number" name="max_price" min="0" step="0.01" inputMode="decimal" defaultValue={value('max_price')} /></label>
                    </fieldset>

                    <div className="filter-actions">
                        <button type="submit" className="button button-small">Apply</button>
                        {hasFilters && <Link to="/shop" className="link-reset">Reset filters</Link>}
                    </div>
                </form>

                <div className="shop-results">
                    <div className="shop-toolbar">
                        <input form="shop-filters" key={`q-${value('q')}`} type="search" name="q" placeholder="Search products" defaultValue={value('q')} aria-label="Search products" maxLength={100} />
                        <label className="sort">Sort
                            <select form="shop-filters" key={`sort-${value('sort')}`} name="sort" defaultValue={value('sort') || 'newest'} onChange={submitOnChange}>
                                {Object.entries(SORT_LABELS).map(([key, label]) => <option key={key} value={key}>{label}</option>)}
                            </select>
                        </label>
                        {value('per_page') && <input form="shop-filters" type="hidden" name="per_page" value={value('per_page')} />}
                    </div>

                    {products.loading && <p className="muted">Loading products…</p>}
                    {products.error && <div className="flash flash-error" role="alert">{products.error.message}</div>}
                    {products.data && products.data.length === 0 && (
                        <div className="empty-state">
                            <p><strong>No products found.</strong></p>
                            <p className="muted">Try other filters or <Link to="/shop">reset them</Link>.</p>
                        </div>
                    )}
                    {products.data && products.data.length > 0 && <ProductGrid products={products.data} />}
                    <Pagination meta={meta} searchParams={searchParams} />
                </div>
            </div>
        </section>
    );
}
