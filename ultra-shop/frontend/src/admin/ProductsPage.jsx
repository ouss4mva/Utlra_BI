import { Link, useNavigate, useSearchParams } from 'react-router';
import Alert from '../components/Alert.jsx';
import Pagination from '../components/Pagination.jsx';
import { useApi } from '../hooks/useApi.js';
import { usePageTitle } from '../hooks/usePageTitle.js';

/** Produits (actifs ou non) : filtres collection, catégorie, état, recherche ; 20 par page. */
export default function ProductsPage() {
    usePageTitle('Admin products');
    const [params] = useSearchParams();
    const navigate = useNavigate();
    const { data: options } = useApi('/admin/products/options');
    const { data: products, meta, error, loading } = useApi(`/admin/products?${params.toString()}`);

    const setFilter = (key, value) => {
        const next = new URLSearchParams(params);
        if (value === '') next.delete(key); else next.set(key, value);
        next.delete('page');
        navigate(`/admin/products?${next.toString()}`);
    };

    return (
        <section>
            <div className="order-head">
                <h1>Products</h1>
                <Link className="button button-small" to="/admin/products/new">New product</Link>
            </div>
            <form className="toolbar toolbar-wrap" role="search" onSubmit={(e) => { e.preventDefault(); setFilter('q', e.currentTarget.q.value.trim()); }}>
                <label htmlFor="f-collection">Collection</label>
                <select id="f-collection" value={params.get('collection') ?? ''} onChange={(e) => setFilter('collection', e.target.value)}>
                    <option value="">All</option>
                    {options?.collections.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
                </select>
                <label htmlFor="f-category">Category</label>
                <select id="f-category" value={params.get('category') ?? ''} onChange={(e) => setFilter('category', e.target.value)}>
                    <option value="">All</option>
                    {options?.categories.map((c) => <option key={c.id} value={c.id}>{c.family ? `${c.family} › ` : ''}{c.name}</option>)}
                </select>
                <label htmlFor="f-active">Status</label>
                <select id="f-active" value={params.get('active') ?? ''} onChange={(e) => setFilter('active', e.target.value)}>
                    <option value="">All</option>
                    <option value="1">Active</option>
                    <option value="0">Inactive</option>
                </select>
                <label htmlFor="f-q" className="visually-hidden">Search</label>
                <input id="f-q" name="q" type="search" placeholder="Name or slug" defaultValue={params.get('q') ?? ''} key={params.get('q') ?? ''} />
                <button type="submit" className="button button-small button-outline">Search</button>
            </form>

            {error && <Alert type="error">{error.message}</Alert>}
            {loading && <p className="muted">Loading products…</p>}
            {products && products.length === 0 && <p className="muted">No product matches these filters.</p>}
            {products && products.length > 0 && (
                <>
                    <p className="muted">{meta.total} product{meta.total === 1 ? '' : 's'}</p>
                    <table className="data-table">
                        <thead>
                            <tr>
                                <th scope="col">Product</th><th scope="col">Category</th><th scope="col">Collection</th>
                                <th scope="col" className="num">EUR</th><th scope="col" className="num">GBP</th><th scope="col" className="num">USD</th>
                                <th scope="col" className="num">Variants</th><th scope="col" className="num">Stock</th><th scope="col">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            {products.map((p) => (
                                <tr key={p.id}>
                                    <td><Link to={`/admin/products/${p.id}`}>{p.name}</Link><br /><span className="hint">{p.slug}</span></td>
                                    <td>{p.category}</td>
                                    <td>{p.collection}</td>
                                    {['EUR', 'GBP', 'USD'].map((cur) => <td key={cur} className="num">{p.prices[cur]?.formatted ?? <span className="text-ko">missing</span>}</td>)}
                                    <td className="num">{p.active_variants}</td>
                                    <td className="num">{p.stock}</td>
                                    <td><span className={`badge ${p.is_active ? 'badge-order-delivered' : 'badge-order-cancelled'}`}>{p.is_active ? 'Active' : 'Inactive'}</span></td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    <Pagination meta={meta} searchParams={params} basePath="/admin/products" />
                </>
            )}
        </section>
    );
}
