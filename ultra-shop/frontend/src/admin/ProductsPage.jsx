import { Link, useNavigate, useSearchParams } from 'react-router';
import Alert from '../components/Alert.jsx';
import Pagination from '../components/Pagination.jsx';
import { useApi } from '../hooks/useApi.js';
import { Badge } from '../components/ui/Badge.jsx';
import { usePageTitle } from '../hooks/usePageTitle.js';
import { useSort } from './useSort.jsx';

/** Produits (actifs ou non) : filtres collection, catégorie, état, recherche ; 20 par page. */
export default function ProductsPage() {
    usePageTitle('Admin products');
    const [params] = useSearchParams();
    const navigate = useNavigate();
    const { data: options } = useApi('/admin/products/options');
    const { data: products, meta, error, loading } = useApi(`/admin/products?${params.toString()}`);
    const { rows, header } = useSort(products, {
        name: (p) => p.name, category: (p) => p.category, collection: (p) => p.collection,
        EUR: (p) => p.prices.EUR?.amount, GBP: (p) => p.prices.GBP?.amount, USD: (p) => p.prices.USD?.amount, MAD: (p) => p.prices.MAD?.amount,
        variants: (p) => p.active_variants, stock: (p) => p.stock, status: (p) => p.is_active,
    });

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
                <select id="f-collection" className="input select" value={params.get('collection') ?? ''} onChange={(e) => setFilter('collection', e.target.value)}>
                    <option value="">All</option>
                    {options?.collections.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
                </select>
                <label htmlFor="f-category">Category</label>
                <select id="f-category" className="input select" value={params.get('category') ?? ''} onChange={(e) => setFilter('category', e.target.value)}>
                    <option value="">All</option>
                    {options?.categories.map((c) => <option key={c.id} value={c.id}>{c.family ? `${c.family} › ` : ''}{c.name}</option>)}
                </select>
                <label htmlFor="f-active">Status</label>
                <select id="f-active" className="input select" value={params.get('active') ?? ''} onChange={(e) => setFilter('active', e.target.value)}>
                    <option value="">All</option>
                    <option value="1">Active</option>
                    <option value="0">Inactive</option>
                </select>
                <label htmlFor="f-q" className="visually-hidden">Search</label>
                <input id="f-q" className="input" name="q" type="search" placeholder="Name or slug" defaultValue={params.get('q') ?? ''} key={params.get('q') ?? ''} />
                <button type="submit" className="button button-small button-secondary">Search</button>
            </form>

            {error && <Alert type="error">{error.message}</Alert>}
            {loading && <p className="muted" role="status">Loading products…</p>}
            {products && products.length === 0 && <p className="muted">No product matches these filters.</p>}
            {products && products.length > 0 && (
                <>
                    <p className="muted table-count">{meta.total} product{meta.total === 1 ? '' : 's'} <span className="hint">· click a column to sort this page</span></p>
                    <div className="table-wrap">
                    <table className="data-table">
                        <thead>
                            <tr>
                                {header('name', 'Product')}{header('category', 'Category')}{header('collection', 'Collection')}
                                {header('EUR', 'EUR', { num: true })}{header('GBP', 'GBP', { num: true })}{header('USD', 'USD', { num: true })}{header('MAD', 'MAD', { num: true })}
                                {header('variants', 'Variants', { num: true })}{header('stock', 'Stock', { num: true })}{header('status', 'Status')}
                            </tr>
                        </thead>
                        <tbody>
                            {rows.map((p) => (
                                <tr key={p.id}>
                                    <td><Link to={`/admin/products/${p.id}`}>{p.name}</Link><br /><span className="hint">{p.slug}</span></td>
                                    <td>{p.category}</td>
                                    <td>{p.collection}</td>
                                    {['EUR', 'GBP', 'USD', 'MAD'].map((cur) => <td key={cur} className="num">{p.prices[cur]?.formatted ?? <span className="text-ko">missing</span>}</td>)}
                                    <td className="num">{p.active_variants}</td>
                                    <td className="num">{p.stock}</td>
                                    <td><Badge tone={p.is_active ? 'success' : 'neutral'}>{p.is_active ? 'Active' : 'Inactive'}</Badge></td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    </div>
                    <Pagination meta={meta} searchParams={params} basePath="/admin/products" />
                </>
            )}
        </section>
    );
}
