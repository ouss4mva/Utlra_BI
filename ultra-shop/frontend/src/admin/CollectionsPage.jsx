import { useState } from 'react';
import { api } from '../api/client.js';
import Alert from '../components/Alert.jsx';
import Field from '../components/Field.jsx';
import { useApi } from '../hooks/useApi.js';
import { usePageTitle } from '../hooks/usePageTitle.js';
import { Badge } from '../components/ui/Badge.jsx';
import { useAction } from './useAction.js';
import { useSort } from './useSort.jsx';

const SEASONS = { SS: 'Spring-Summer', AW: 'Autumn-Winter' };

/**
 * Collections : création et modification (ni suppression ni désactivation).
 * Saison, année et date de lancement sont figées dès qu'un produit y est rattaché.
 */
export default function CollectionsPage() {
    usePageTitle('Admin collections');
    const [version, setVersion] = useState(0);
    const [editing, setEditing] = useState(null);
    const [notice, setNotice] = useState(null);
    const { data: collections, error, loading } = useApi(`/admin/collections?v=${version}`, { keepPrevious: true });
    const { rows, header } = useSort(collections, { code: (c) => [c.season_year, c.code], name: (c) => c.name, launch: (c) => c.launch_date, products: (c) => c.product_count });

    const saved = (text) => {
        setEditing(null);
        setNotice({ type: 'success', text });
        setVersion((v) => v + 1);
    };

    return (
        <section>
            <div className="order-head">
                <h1>Collections</h1>
                {editing === null && <button type="button" className="button button-small" onClick={() => { setNotice(null); setEditing('new'); }}>New collection</button>}
            </div>
            <p className="muted">The homepage shows the most recent launched collection that has active products.</p>
            {notice && <Alert type={notice.type}>{notice.text}</Alert>}
            {editing !== null && <CollectionForm key={editing === 'new' ? 'new' : editing.id} collection={editing === 'new' ? null : editing} onSaved={saved} onCancel={() => setEditing(null)} />}
            {error && <Alert type="error">{error.message}</Alert>}
            {loading && !collections && <p className="muted" role="status">Loading collections…</p>}
            {collections && (
                <div className="table-wrap">
                <table className="data-table">
                    <thead>
                        <tr>{header('code', 'Code')}{header('name', 'Name')}{header('launch', 'Launch date')}{header('products', 'Products', { num: true })}<th scope="col"><span className="visually-hidden">Actions</span></th></tr>
                    </thead>
                    <tbody>
                        {rows.map((c) => (
                            <tr key={c.id}>
                                <td><strong>{c.code}</strong>{c.is_current && <> <Badge tone="accent">Homepage</Badge></>}</td>
                                <td>{c.name}</td>
                                <td>{c.launch_date}</td>
                                <td className="num">{c.product_count}</td>
                                <td className="actions"><button type="button" className="button button-small button-secondary" onClick={() => { setNotice(null); setEditing(c); }}>Edit</button></td>
                            </tr>
                        ))}
                    </tbody>
                </table>
                </div>
            )}
        </section>
    );
}

function CollectionForm({ collection, onSaved, onCancel }) {
    const save = useAction();
    const [form, setForm] = useState({
        name: collection?.name ?? '',
        season: collection?.season ?? '',
        season_year: collection ? String(collection.season_year) : '',
        launch_date: collection?.launch_date ?? '',
        description: collection?.description ?? '',
    });
    const set = (key) => (e) => setForm((f) => ({ ...f, [key]: e.target.value }));
    const err = save.fields;
    const locked = collection?.locked.season ?? null; // même raison pour les trois champs

    async function submit(event) {
        event.preventDefault();
        const done = await save.run(() => api(collection ? `/admin/collections/${collection.id}` : '/admin/collections', { method: collection ? 'PUT' : 'POST', body: form }));
        if (done) onSaved(`Collection ${done.code} ${collection ? 'saved' : 'created'}.`);
    }

    return (
        <form className="form admin-form panel" onSubmit={submit} noValidate>
            <h2>{collection ? `Edit ${collection.code}` : 'New collection'}</h2>
            {locked && <p className="hint">Season, year and launch date are read-only. {locked}</p>}
            <div className="form-row">
                <Field id="col-name" label="Name" error={err.name}><input value={form.name} onChange={set('name')} maxLength={80} /></Field>
                <Field id="col-season" label="Season" error={err.season}>
                    <select value={form.season} onChange={set('season')} disabled={Boolean(locked)}>
                        <option value="">Choose</option>
                        {Object.entries(SEASONS).map(([value, label]) => <option key={value} value={value}>{label} ({value})</option>)}
                    </select>
                </Field>
                <Field id="col-year" label="Year" error={err.season_year}><input inputMode="numeric" value={form.season_year} onChange={set('season_year')} readOnly={Boolean(locked)} placeholder="2027" /></Field>
                <Field id="col-launch" label="Launch date" error={err.launch_date}><input type="date" value={form.launch_date} onChange={set('launch_date')} readOnly={Boolean(locked)} /></Field>
            </div>
            <Field id="col-description" label="Description" hint="(optional)" error={err.description}><textarea rows={2} value={form.description} onChange={set('description')} maxLength={5000} /></Field>
            {save.error && <Alert type="error">{save.error}</Alert>}
            <div className="form-actions">
                <button type="submit" className="button button-small" disabled={save.busy}>{save.busy ? 'Saving…' : collection ? 'Save collection' : 'Create collection'}</button>
                <button type="button" className="link-button" onClick={onCancel} disabled={save.busy}>Cancel</button>
            </div>
        </form>
    );
}
