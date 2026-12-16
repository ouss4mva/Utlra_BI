import { useState } from 'react';
import { Link } from 'react-router';
import { useAuth } from '../auth/AuthContext.jsx';
import Alert from '../components/Alert.jsx';
import AuthLayout from '../components/AuthLayout.jsx';
import Field from '../components/Field.jsx';
import Button from '../components/ui/Button.jsx';
import { useApi } from '../hooks/useApi.js';
import { usePageTitle } from '../hooks/usePageTitle.js';

const EMPTY_FORM = {
    first_name: '',
    last_name: '',
    email: '',
    password: '',
    password_confirmation: '',
    country: '',
    city: '',
    gender: '',
    birth_date: '',
    marketing_opt_in: false,
};

const GENDERS = [
    ['F', 'Female'],
    ['M', 'Male'],
    ['X', 'Non-binary / other'],
];

/** Date maximale du sélecteur : 18 ans aujourd'hui (la règle est vérifiée par PHP). */
function adultMaxDate() {
    const d = new Date();
    d.setFullYear(d.getFullYear() - 18);
    return d.toISOString().slice(0, 10);
}

/**
 * Inscription. Toutes les règles sont vérifiées par l'API (422 + fields, 409 e-mail pris) ;
 * la redirection vers /account est faite par RequireGuest une fois le client connecté.
 */
export default function RegisterPage() {
    usePageTitle('Create your account');
    const { register } = useAuth();
    const [form, setForm] = useState(EMPTY_FORM);
    const [errors, setErrors] = useState({});
    const [message, setMessage] = useState(null);
    const [submitting, setSubmitting] = useState(false);

    const countries = useApi('/countries');
    // Villes du pays choisi (GET /api/v1/countries/{iso}/cities)
    const cities = useApi(form.country ? `/countries/${encodeURIComponent(form.country)}/cities` : null);

    function update(name, value) {
        setForm((previous) => ({
            ...previous,
            [name]: value,
            ...(name === 'country' ? { city: '' } : {}), // nouveau pays : ville à rechoisir
        }));
    }

    const bind = (name) => ({
        name,
        value: form[name],
        onChange: (e) => update(name, e.target.value),
    });

    async function handleSubmit(event) {
        event.preventDefault();
        setSubmitting(true);
        setErrors({});
        setMessage(null);
        try {
            await register(form);
        } catch (err) {
            setErrors(err.fields || {});
            setMessage(err.status === 422 ? 'Please correct the highlighted fields.' : err.message);
            setForm((previous) => ({ ...previous, password: '', password_confirmation: '' }));
            setSubmitting(false);
        }
    }

    let cityPlaceholder = 'Select a city';
    if (!form.country) cityPlaceholder = 'Select a country first';
    else if (cities.loading) cityPlaceholder = 'Loading cities…';
    else if (cities.error) cityPlaceholder = 'Could not load cities';
    else if (cities.data?.length === 0) cityPlaceholder = 'No city available';

    return (
        <AuthLayout
            wide
            title="Create your account"
            intro={<>Already have an account? <Link to="/login">Sign in</Link></>}
            aside={{ title: 'Join Ultra.', points: ['Prices in your own currency', 'Free delivery above the threshold of your country', 'Returns within 30 days of delivery'] }}
        >
            <Alert type="error">{message}</Alert>

            <form className="form" onSubmit={handleSubmit} noValidate>
                <div className="form-row">
                    <Field id="first_name" label="First name" error={errors.first_name}>
                        <input maxLength={60} required autoComplete="given-name" {...bind('first_name')} />
                    </Field>
                    <Field id="last_name" label="Last name" error={errors.last_name}>
                        <input maxLength={60} required autoComplete="family-name" {...bind('last_name')} />
                    </Field>
                </div>

                <Field id="email" label="Email" error={errors.email}>
                    <input type="email" maxLength={150} required autoComplete="email" {...bind('email')} />
                </Field>

                <div className="form-row">
                    <Field id="password" label="Password" hint="(8 characters minimum)" error={errors.password}>
                        <input type="password" minLength={8} required autoComplete="new-password" {...bind('password')} />
                    </Field>
                    <Field id="password_confirmation" label="Confirm password" error={errors.password_confirmation}>
                        <input type="password" minLength={8} required autoComplete="new-password" {...bind('password_confirmation')} />
                    </Field>
                </div>

                <div className="form-row">
                    <Field id="country" label="Country" error={errors.country}>
                        <select required {...bind('country')}>
                            <option value="">{countries.loading ? 'Loading countries…' : 'Select a country'}</option>
                            {(countries.data || []).map((c) => (
                                <option key={c.iso_code} value={c.iso_code}>{c.name}</option>
                            ))}
                        </select>
                    </Field>
                    <Field id="city" label="City" error={errors.city}>
                        <select required disabled={!form.country || cities.loading} {...bind('city')}>
                            <option value="">{cityPlaceholder}</option>
                            {(cities.data || []).map((c) => (
                                <option key={c.id} value={String(c.id)}>{c.name}</option>
                            ))}
                        </select>
                    </Field>
                </div>

                <div className="form-row">
                    <Field id="gender" label="Gender" hint="(optional)" error={errors.gender}>
                        <select {...bind('gender')}>
                            <option value="">Prefer not to say</option>
                            {GENDERS.map(([code, label]) => (
                                <option key={code} value={code}>{label}</option>
                            ))}
                        </select>
                    </Field>
                    <Field id="birth_date" label="Date of birth" hint="(optional, 18+)" error={errors.birth_date}>
                        <input type="date" max={adultMaxDate()} {...bind('birth_date')} />
                    </Field>
                </div>

                <div className="field field-check">
                    <input
                        id="marketing_opt_in" name="marketing_opt_in" type="checkbox"
                        checked={form.marketing_opt_in}
                        onChange={(e) => update('marketing_opt_in', e.target.checked)}
                    />
                    <label htmlFor="marketing_opt_in">Send me news and offers from Ultra</label>
                </div>

                <Button type="submit" size="lg" block loading={submitting}>
                    {submitting ? 'Creating account…' : 'Create account'}
                </Button>
            </form>
        </AuthLayout>
    );
}
