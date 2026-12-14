import { useState } from 'react';
import { api } from '../api/client.js';
import Alert from '../components/Alert.jsx';
import Field from '../components/Field.jsx';
import { useApi } from '../hooks/useApi.js';
import { usePageTitle } from '../hooks/usePageTitle.js';
import { useAction } from './useAction.js';
import { useSort } from './useSort.jsx';

const STATE_LABELS = { valid: 'Valid today', inactive: 'Inactive', not_started: 'Not started', expired: 'Expired', exhausted: 'Used up' };

/**
 * Codes promo : liste, création, modification, activation. Jamais supprimés.
 * times_used n'est jamais modifiable ; code et campagne UTM sont figés dès la première utilisation.
 */
export default function CouponsPage() {
    usePageTitle('Admin coupons');
    const [version, setVersion] = useState(0);
    const [editing, setEditing] = useState(null); // coupon en cours de modification, 'new' ou null
    const [notice, setNotice] = useState(null);
    const { data: coupons, error, loading } = useApi(`/admin/coupons?v=${version}`, { keepPrevious: true });
    const toggle = useAction();
    const { rows, header } = useSort(coupons, {
        code: (c) => c.code, discount: (c) => Number(c.discount_percent), dates: (c) => c.start_date ?? c.end_date,
        used: (c) => c.times_used, utm: (c) => c.utm_campaign, state: (c) => STATE_LABELS[c.state] ?? c.state,
    });

    const saved = (text) => {
        setEditing(null);
        setNotice({ type: 'success', text });
        setVersion((v) => v + 1);
    };

    async function setActive(c) {
        const done = await toggle.run(() => api(`/admin/coupons/${c.id}/activation`, { method: 'POST', body: { is_active: !c.is_active } }));
        if (done) saved(`${c.code} ${done.is_active ? 'activated' : 'deactivated'}.`);
    }

    return (
        <section>
            <div className="order-head">
                <h1>Coupons</h1>
                {editing === null && <button type="button" className="button button-small" onClick={() => { setNotice(null); setEditing('new'); }}>New coupon</button>}
            </div>
            {notice && <Alert type={notice.type}>{notice.text}</Alert>}
            {toggle.error && <Alert type="error">{toggle.error}</Alert>}
            {editing !== null && <CouponForm key={editing === 'new' ? 'new' : editing.id} coupon={editing === 'new' ? null : editing} onSaved={saved} onCancel={() => setEditing(null)} />}
            {error && <Alert type="error">{error.message}</Alert>}
            {loading && !coupons && <p className="muted" role="status">Loading coupons…</p>}
            {coupons && (
                <div className="table-wrap">
                <table className="data-table">
                    <thead>
                        <tr>{header('code', 'Code')}{header('discount', 'Discount', { num: true })}{header('dates', 'Dates')}{header('used', 'Used', { num: true })}{header('utm', 'UTM campaign')}{header('state', 'State')}<th scope="col"><span className="visually-hidden">Actions</span></th></tr>
                    </thead>
                    <tbody>
                        {rows.map((c) => (
                            <tr key={c.id}>
                                <td><strong>{c.code}</strong></td>
                                <td className="num">{c.discount_percent} %</td>
                                <td>{c.start_date ?? '…'} → {c.end_date ?? '…'}</td>
                                <td className="num">{c.times_used}{c.max_uses !== null && ` / ${c.max_uses}`}</td>
                                <td>{c.utm_campaign ?? <span className="muted">none</span>}</td>
                                <td><span className={`badge badge-${c.state === 'valid' ? 'success' : c.state === 'inactive' ? 'neutral' : 'warning'}`}>{STATE_LABELS[c.state] ?? c.state}</span></td>
                                <td className="actions">
                                    <button type="button" className="button button-small button-secondary" onClick={() => { setNotice(null); setEditing(c); }}>Edit</button>{' '}
                                    <button type="button" className="link-button" onClick={() => setActive(c)} disabled={toggle.busy}>{c.is_active ? 'Deactivate' : 'Activate'}</button>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
                </div>
            )}
        </section>
    );
}

/** Création ou modification ; champs figés en lecture seule avec leur raison. */
function CouponForm({ coupon, onSaved, onCancel }) {
    const save = useAction();
    const [form, setForm] = useState({
        code: coupon?.code ?? '',
        discount_percent: coupon?.discount_percent ?? '',
        start_date: coupon?.start_date ?? '',
        end_date: coupon?.end_date ?? '',
        max_uses: coupon?.max_uses === null || coupon?.max_uses === undefined ? '' : String(coupon.max_uses),
        utm_campaign: coupon?.utm_campaign ?? '',
    });
    const set = (key) => (e) => setForm((f) => ({ ...f, [key]: e.target.value }));
    const err = save.fields;
    const lockedCode = coupon?.locked.code;
    const lockedUtm = coupon?.locked.utm_campaign;

    async function submit(event) {
        event.preventDefault();
        const done = await save.run(() => api(coupon ? `/admin/coupons/${coupon.id}` : '/admin/coupons', { method: coupon ? 'PUT' : 'POST', body: form }));
        if (done) onSaved(`Coupon ${done.code} ${coupon ? 'saved' : 'created'}.`);
    }

    return (
        <form className="form admin-form panel" onSubmit={submit} noValidate>
            <h2>{coupon ? `Edit ${coupon.code}` : 'New coupon'}</h2>
            {coupon && <p className="muted">Used {coupon.times_used} time(s) — this counter is updated by orders only.</p>}
            <div className="form-row">
                <Field id="c-code" label="Code" hint={lockedCode ? `(${lockedCode})` : '(4–30: A-Z 0-9 _ -)'} error={err.code}>
                    <input value={form.code} onChange={set('code')} readOnly={Boolean(lockedCode)} maxLength={30} style={{ textTransform: 'uppercase' }} />
                </Field>
                <Field id="c-percent" label="Discount %" hint="(1 to 100)" error={err.discount_percent}><input inputMode="decimal" value={form.discount_percent} onChange={set('discount_percent')} placeholder="15" /></Field>
                <Field id="c-utm" label="UTM campaign" hint={lockedUtm ? `(${lockedUtm})` : '(a-z 0-9 _)'} error={err.utm_campaign}>
                    <input value={form.utm_campaign} onChange={set('utm_campaign')} readOnly={Boolean(lockedUtm)} maxLength={40} placeholder="aw27_launch" />
                </Field>
            </div>
            <div className="form-row">
                <Field id="c-start" label="Start date" hint="(optional)" error={err.start_date}><input type="date" value={form.start_date} onChange={set('start_date')} /></Field>
                <Field id="c-end" label="End date" hint="(optional)" error={err.end_date}><input type="date" value={form.end_date} onChange={set('end_date')} /></Field>
                <Field id="c-max" label="Max uses" hint="(empty = no limit)" error={err.max_uses}><input inputMode="numeric" value={form.max_uses} onChange={set('max_uses')} /></Field>
            </div>
            {save.error && <Alert type="error">{save.error}</Alert>}
            <div className="form-actions">
                <button type="submit" className="button button-small" disabled={save.busy}>{save.busy ? 'Saving…' : coupon ? 'Save coupon' : 'Create coupon'}</button>
                <button type="button" className="link-button" onClick={onCancel} disabled={save.busy}>Cancel</button>
            </div>
        </form>
    );
}
