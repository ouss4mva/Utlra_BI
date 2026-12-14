import { useState } from 'react';
import { api } from '../../api/client.js';
import { useAuth } from '../../auth/AuthContext.jsx';
import Alert from '../../components/Alert.jsx';
import Field from '../../components/Field.jsx';
import Button from '../../components/ui/Button.jsx';
import { useApi } from '../../hooks/useApi.js';
import { usePageTitle } from '../../hooks/usePageTitle.js';

const GENDERS = [['F', 'Female'], ['M', 'Male'], ['X', 'Non-binary / other']];

/** Formulaire à partir du profil public (jamais role, e-mail ou palier : non modifiables). */
function formFrom(user) {
    return {
        first_name: user.first_name ?? '',
        last_name: user.last_name ?? '',
        phone: user.phone ?? '',
        gender: user.gender ?? '',
        birth_date: user.birth_date ?? '',
        marketing_opt_in: Boolean(user.marketing_opt_in),
        country: user.country_iso ?? '',
        city_id: user.city_id ? String(user.city_id) : '',
    };
}

/**
 * Profil : PUT /api/v1/account/profile. Pays puis ville en cascade (API de géographie).
 * Changer de ville = le client déménage ; ses anciennes commandes gardent leur ville de livraison.
 */
export default function ProfilePage() {
    usePageTitle('My profile');
    const { user, refresh } = useAuth();
    const [form, setForm] = useState(() => formFrom(user));
    const [errors, setErrors] = useState({});
    const [message, setMessage] = useState(null);
    const [saving, setSaving] = useState(false);

    const countries = useApi('/countries');
    const cities = useApi(form.country ? `/countries/${encodeURIComponent(form.country)}/cities` : null);

    function update(name, value) {
        setMessage(null);
        setForm((previous) => ({ ...previous, [name]: value, ...(name === 'country' ? { city_id: '' } : {}) }));
    }
    const bind = (name) => ({ name, value: form[name], onChange: (e) => update(name, e.target.value) });

    async function submit(event) {
        event.preventDefault();
        setSaving(true);
        setErrors({});
        try {
            const profile = await api('/account/profile', { method: 'PUT', body: { ...form, city_id: form.city_id === '' ? null : Number(form.city_id) } });
            await refresh(); // prénom de l'en-tête, ville et devise
            setForm(formFrom(profile));
            setMessage({ type: 'success', text: 'Your profile has been saved.' });
        } catch (err) {
            setErrors(err.fields || {});
            setMessage({ type: 'error', text: err.status === 422 ? 'Please correct the highlighted fields.' : err.message });
        } finally {
            setSaving(false);
        }
    }

    let cityPlaceholder = 'Select a city';
    if (!form.country) cityPlaceholder = 'Select a country first';
    else if (cities.loading) cityPlaceholder = 'Loading cities…';
    else if (cities.error) cityPlaceholder = 'Could not load cities';

    return (
        <section className="account-form-page">
            <header className="account-head">
                <h1>My profile</h1>
                <p className="muted">Email: <strong>{user.email}</strong> <span className="hint">(cannot be changed)</span></p>
            </header>

            <form className="form card account-form" onSubmit={submit} noValidate>
                <div className="form-row">
                    <Field id="first_name" label="First name" error={errors.first_name}>
                        <input maxLength={60} required autoComplete="given-name" {...bind('first_name')} />
                    </Field>
                    <Field id="last_name" label="Last name" error={errors.last_name}>
                        <input maxLength={60} required autoComplete="family-name" {...bind('last_name')} />
                    </Field>
                </div>
                <div className="form-row">
                    <Field id="country" label="Country" error={errors.country}>
                        <select required {...bind('country')}>
                            <option value="">{countries.loading ? 'Loading countries…' : 'Select a country'}</option>
                            {(countries.data || []).map((c) => <option key={c.iso_code} value={c.iso_code}>{c.name}</option>)}
                        </select>
                    </Field>
                    <Field id="city_id" label="City" error={errors.city_id}>
                        <select required disabled={!form.country || cities.loading} {...bind('city_id')}>
                            <option value="">{cityPlaceholder}</option>
                            {(cities.data || []).map((c) => <option key={c.id} value={String(c.id)}>{c.name}</option>)}
                        </select>
                    </Field>
                </div>
                <p className="hint">Moving? Your past orders keep their delivery address. Your shopping currency follows your country.</p>
                <div className="form-row">
                    <Field id="phone" label="Phone" hint="(optional)" error={errors.phone}>
                        <input type="tel" maxLength={30} autoComplete="tel" {...bind('phone')} />
                    </Field>
                    <Field id="gender" label="Gender" hint="(optional)" error={errors.gender}>
                        <select {...bind('gender')}>
                            <option value="">Prefer not to say</option>
                            {GENDERS.map(([code, label]) => <option key={code} value={code}>{label}</option>)}
                        </select>
                    </Field>
                    <Field id="birth_date" label="Date of birth" hint="(optional, 18+)" error={errors.birth_date}>
                        <input type="date" {...bind('birth_date')} />
                    </Field>
                </div>
                <div className="field field-check">
                    <input id="marketing_opt_in" type="checkbox" checked={form.marketing_opt_in} onChange={(e) => update('marketing_opt_in', e.target.checked)} />
                    <label htmlFor="marketing_opt_in">Send me news and offers from Ultra</label>
                </div>
                {message && <Alert type={message.type}>{message.text}</Alert>}
                <div className="form-actions"><Button type="submit" loading={saving}>{saving ? 'Saving…' : 'Save profile'}</Button></div>
            </form>
        </section>
    );
}
