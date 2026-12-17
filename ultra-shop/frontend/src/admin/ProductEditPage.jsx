import { Fragment, useState } from 'react';
import { Link, useLocation, useNavigate, useParams } from 'react-router';
import { api } from '../api/client.js';
import Alert from '../components/Alert.jsx';
import Field from '../components/Field.jsx';
import { useApi } from '../hooks/useApi.js';
import { usePageTitle } from '../hooks/usePageTitle.js';
import NotFoundPage from '../pages/NotFoundPage.jsx';
import { Badge } from '../components/ui/Badge.jsx';
import Icon from '../components/ui/Icon.jsx';
import { ErrorState } from '../components/ui/States.jsx';
import { useAction } from './useAction.js';
import { useSort } from './useSort.jsx';

const CURRENCIES = ['EUR', 'GBP', 'USD', 'MAD'];
const REASON_LABELS = { restock: 'Restock', inventory_correction: 'Inventory correction', damaged: 'Damaged', other: 'Other' };

/**
 * Création (/admin/products/new) ou modification (/admin/products/:id) d'un produit :
 * champs, 3 prix obligatoires, activation, variantes et ajustements de stock.
 */
export default function ProductEditPage() {
    const { id } = useParams();
    const isNew = id === undefined;
    const valid = isNew || /^\d{1,9}$/.test(id);
    const location = useLocation();
    const [version, setVersion] = useState(0);
    const { data: options, error: optionsError } = useApi('/admin/products/options');
    const { data: product, error, loading } = useApi(!isNew && valid ? `/admin/products/${id}?v=${version}` : null, { keepPrevious: true });
    usePageTitle(isNew ? 'New product' : product ? `Edit ${product.name}` : 'Product');

    if (!valid || error?.status === 404) return <NotFoundPage />;
    if (error || optionsError) return <ErrorState title="This product could not be loaded" message={(error || optionsError).message} />;
    if (!options || (!isNew && !product)) return <p className="muted" role="status">{loading || !options ? 'Loading…' : ''}</p>;

    const reload = () => setVersion((v) => v + 1);

    return (
        <section>
            <p className="back-link"><Link to="/admin/products" className="link-back"><Icon name="arrow" size={16} className="icon-flip" /> Products</Link></p>
            <div className="order-head">
                <h1>{isNew ? 'New product' : product.name}</h1>
                {!isNew && <Badge tone={product.is_active ? 'success' : 'neutral'}>{product.is_active ? 'Active' : 'Inactive'}</Badge>}
            </div>
            {location.state?.notice && <Alert type="success">{location.state.notice}</Alert>}
            {!isNew && <Activation product={product} onDone={reload} />}
            <ProductForm key={product?.id ?? 'new'} product={isNew ? null : product} options={options} onSaved={reload} />
            {!isNew && <Variants product={product} options={options} onChange={reload} />}
        </section>
    );
}

/** Activer (3 prix et une variante active exigés par PHP) ou désactiver. */
function Activation({ product, onDone }) {
    const toggle = useAction();
    const target = !product.is_active;
    async function send() {
        const done = await toggle.run(
            () => api(`/admin/products/${product.id}/activation`, { method: 'POST', body: { is_active: target } }),
            target ? 'Product activated: it is now visible in the shop.' : 'Product deactivated: it is hidden from the shop and refused at checkout.',
        );
        if (done) onDone();
    }
    return (
        <div className="panel admin-panel">
            {product.is_active
                ? <p>This product is visible in the shop.</p>
                : <p>This product is hidden from the shop.{product.activation_problems.length > 0 && <> To activate it: {product.activation_problems.join(' ')}</>}</p>}
            <button type="button" className={`button button-small ${target ? '' : 'button-secondary'}`} onClick={send} disabled={toggle.busy}>
                {toggle.busy ? 'Saving…' : target ? 'Activate' : 'Deactivate'}
            </button>
            {toggle.success && <Alert type="success">{toggle.success}</Alert>}
            {toggle.error && <Alert type="error">{toggle.error}</Alert>}
        </div>
    );
}

/** Champs du produit et 3 prix ("49.90" : point décimal, 2 décimales au plus). */
function ProductForm({ product, options, onSaved }) {
    const navigate = useNavigate();
    const save = useAction();
    const [form, setForm] = useState(() => ({
        name: product?.name ?? '',
        category_id: product ? String(product.category_id) : '',
        collection_id: product ? String(product.collection_id) : '',
        gender: product?.gender ?? '',
        material: product?.material ?? '',
        description: product?.description ?? '',
        unit_cost_eur: product?.unit_cost_eur.input ?? '',
        image_url: product?.image_url ?? '',
        prices: Object.fromEntries(CURRENCIES.map((c) => [c, product?.prices[c]?.input ?? ''])),
    }));
    const set = (key) => (e) => setForm((f) => ({ ...f, [key]: e.target.value }));
    const setPrice = (cur) => (e) => setForm((f) => ({ ...f, prices: { ...f.prices, [cur]: e.target.value } }));
    const err = save.fields;

    async function submit(event) {
        event.preventDefault();
        const saved = await save.run(
            () => api(product ? `/admin/products/${product.id}` : '/admin/products', { method: product ? 'PUT' : 'POST', body: form }),
            'Product saved.',
        );
        if (!saved) return;
        if (product) onSaved();
        else navigate(`/admin/products/${saved.id}`, { state: { notice: `Product created (slug: ${saved.slug}). Add a variant, then activate it.` } });
    }

    return (
        <form className="form admin-form panel" onSubmit={submit} noValidate>
            <h2>Details</h2>
            <div className="form-row">
                <Field id="p-name" label="Name" error={err.name}><input value={form.name} onChange={set('name')} maxLength={150} required /></Field>
                <Field id="p-slug" label="Slug" hint={product ? '(locked: never changes after creation)' : '(generated from the name)'}>
                    <input value={product?.slug ?? ''} readOnly placeholder="generated on save" />
                </Field>
            </div>
            <div className="form-row">
                <Field id="p-category" label="Category" error={err.category_id}>
                    <select value={form.category_id} onChange={set('category_id')} required>
                        <option value="">Choose a sub-category</option>
                        {options.categories.map((c) => <option key={c.id} value={c.id}>{c.family ? `${c.family} › ` : ''}{c.name}</option>)}
                    </select>
                </Field>
                <Field id="p-collection" label="Collection" error={err.collection_id}>
                    <select value={form.collection_id} onChange={set('collection_id')} required>
                        <option value="">Choose a collection</option>
                        {options.collections.map((c) => <option key={c.id} value={c.id}>{c.name} ({c.code})</option>)}
                    </select>
                </Field>
                <Field id="p-gender" label="Gender" error={err.gender}>
                    <select value={form.gender} onChange={set('gender')} required>
                        <option value="">Choose</option>
                        {options.genders.map((g) => <option key={g} value={g}>{g}</option>)}
                    </select>
                </Field>
            </div>
            <div className="form-row">
                <Field id="p-material" label="Material" hint="(optional)" error={err.material}><input value={form.material} onChange={set('material')} maxLength={100} /></Field>
                <Field id="p-image" label="Image URL" hint="(https://… or /path)" error={err.image_url}><input value={form.image_url} onChange={set('image_url')} maxLength={255} placeholder="/assets/img/products/…" /></Field>
            </div>
            <Field id="p-description" label="Description" hint="(optional)" error={err.description}><textarea rows={3} value={form.description} onChange={set('description')} maxLength={5000} /></Field>

            <h2>Cost and prices</h2>
            <p className="muted">Decimal point, at most 2 decimals (49.90). Changing a price never changes past orders.</p>
            <div className="form-row">
                <Field id="p-cost" label="Unit cost (EUR)" error={err.unit_cost_eur}><input inputMode="decimal" value={form.unit_cost_eur} onChange={set('unit_cost_eur')} placeholder="12.50" required /></Field>
                {CURRENCIES.map((cur) => (
                    <Field key={cur} id={`p-price-${cur}`} label={`Price ${cur}`} error={err[`prices.${cur}`]}>
                        <input inputMode="decimal" value={form.prices[cur]} onChange={setPrice(cur)} placeholder="49.90" required />
                    </Field>
                ))}
            </div>
            {save.error && <Alert type="error">{save.error}</Alert>}
            {save.success && <Alert type="success">{save.success}</Alert>}
            <button type="submit" className="button" disabled={save.busy}>{save.busy ? 'Saving…' : product ? 'Save changes' : 'Create product'}</button>
        </form>
    );
}

/** Variantes : liste avec stock, activation, ajustement de stock ; ajout d'une variante. */
function Variants({ product, options, onChange }) {
    const [open, setOpen] = useState(null); // variante dont le formulaire de stock est ouvert
    const toggle = useAction();
    const [notice, setNotice] = useState(null);
    const { rows, header } = useSort(product.variants, { sku: (v) => v.sku, size: (v) => v.size, color: (v) => v.color, stock: (v) => v.stock_qty, status: (v) => v.is_active });

    async function setActive(variant, active) {
        const done = await toggle.run(() => api(`/admin/variants/${variant.id}`, { method: 'PATCH', body: { is_active: active } }));
        if (done) {
            setNotice(done.warning
                ? { type: 'error', text: done.warning }
                : { type: 'success', text: `${variant.sku} ${active ? 'activated' : 'deactivated'}.` });
            onChange();
        }
    }

    return (
        <div className="admin-section">
            <h2>Variants and stock</h2>
            {notice && <Alert type={notice.type}>{notice.text}</Alert>}
            {toggle.error && <Alert type="error">{toggle.error}</Alert>}
            {product.variants.length === 0 ? <p className="muted">No variant yet: add one below.</p> : (
                <div className="table-wrap">
                <table className="data-table">
                    <thead>
                        <tr>{header('sku', 'SKU')}{header('size', 'Size')}{header('color', 'Colour')}{header('stock', 'Stock', { num: true })}{header('status', 'Status')}<th scope="col"><span className="visually-hidden">Actions</span></th></tr>
                    </thead>
                    <tbody>
                        {rows.map((v) => (
                            <Fragment key={v.id}>
                                <tr>
                                    <td>{v.sku}</td>
                                    <td>{v.size}</td>
                                    <td>{v.color}</td>
                                    <td className={`num ${v.stock_qty <= 5 ? 'text-ko' : ''}`}>{v.stock_qty}</td>
                                    <td><Badge tone={v.is_active ? 'success' : 'neutral'}>{v.is_active ? 'Active' : 'Inactive'}</Badge></td>
                                    <td className="actions">
                                        <button type="button" className="button button-small button-secondary" aria-expanded={open === v.id} onClick={() => setOpen(open === v.id ? null : v.id)}>Adjust stock</button>{' '}
                                        <button type="button" className="link-button" onClick={() => setActive(v, !v.is_active)} disabled={toggle.busy}>{v.is_active ? 'Deactivate' : 'Activate'}</button>
                                    </td>
                                </tr>
                                {open === v.id && (
                                    <tr className="return-row">
                                        <td colSpan={6}><StockForm variant={v} reasons={options.stock_reasons} onDone={(text) => { setOpen(null); setNotice({ type: 'success', text }); onChange(); }} /></td>
                                    </tr>
                                )}
                            </Fragment>
                        ))}
                    </tbody>
                </table>
                </div>
            )}
            <AddVariant productId={product.id} onDone={(text) => { setNotice({ type: 'success', text }); onChange(); }} />
        </div>
    );
}

/** Ajustement : delta entier non nul (+10, -3) et motif ; le stock ne passe jamais sous 0 (refus 422). */
function StockForm({ variant, reasons, onDone }) {
    const send = useAction();
    const [delta, setDelta] = useState('');
    const [reason, setReason] = useState('');
    const prefix = `stock-${variant.id}`;

    async function submit(event) {
        event.preventDefault();
        const done = await send.run(() => api(`/admin/variants/${variant.id}/stock`, { method: 'POST', body: { delta, reason } }));
        if (done) onDone(`${variant.sku}: stock ${variant.stock_qty} → ${done.stock_qty}.`);
    }

    return (
        <form className="return-form" onSubmit={submit} noValidate>
            <p className="muted">Current stock: {variant.stock_qty}. Enter a change, e.g. 10 to add or -3 to remove.</p>
            <div className="form-row">
                <Field id={`${prefix}-delta`} label="Change" error={send.fields.delta}><input inputMode="numeric" value={delta} onChange={(e) => setDelta(e.target.value)} placeholder="+10 or -3" /></Field>
                <Field id={`${prefix}-reason`} label="Reason" error={send.fields.reason}>
                    <select value={reason} onChange={(e) => setReason(e.target.value)}>
                        <option value="">Choose a reason</option>
                        {reasons.map((r) => <option key={r} value={r}>{REASON_LABELS[r] ?? r}</option>)}
                    </select>
                </Field>
            </div>
            {send.error && <Alert type="error">{send.error}</Alert>}
            <button type="submit" className="button button-small" disabled={send.busy}>{send.busy ? 'Saving…' : 'Apply'}</button>
        </form>
    );
}

/** Nouvelle variante : SKU unique, taille, coloris, stock initial. */
function AddVariant({ productId, onDone }) {
    const send = useAction();
    const empty = { sku: '', size: '', color: '', stock: '0' };
    const [form, setForm] = useState(empty);
    const set = (key) => (e) => setForm((f) => ({ ...f, [key]: e.target.value }));

    async function submit(event) {
        event.preventDefault();
        const done = await send.run(() => api(`/admin/products/${productId}/variants`, { method: 'POST', body: form }));
        if (done) {
            setForm(empty);
            onDone(`Variant ${done.sku} added.`);
        }
    }

    return (
        <form className="form admin-subform" onSubmit={submit} noValidate>
            <h3>Add a variant</h3>
            <div className="form-row">
                <Field id="v-sku" label="SKU" error={send.fields.sku}><input value={form.sku} onChange={set('sku')} maxLength={40} placeholder="ULT-TEE-BLK-M" /></Field>
                <Field id="v-size" label="Size" error={send.fields.size}><input value={form.size} onChange={set('size')} maxLength={10} placeholder="M" /></Field>
                <Field id="v-color" label="Colour" error={send.fields.color}><input value={form.color} onChange={set('color')} maxLength={40} placeholder="Black" /></Field>
                <Field id="v-stock" label="Initial stock" error={send.fields.stock}><input inputMode="numeric" value={form.stock} onChange={set('stock')} /></Field>
            </div>
            {send.error && <Alert type="error">{send.error}</Alert>}
            <button type="submit" className="button button-small" disabled={send.busy}>{send.busy ? 'Adding…' : 'Add variant'}</button>
        </form>
    );
}
