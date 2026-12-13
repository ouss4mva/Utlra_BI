import { useState } from 'react';
import { api, setCsrfToken } from '../../api/client.js';
import Alert from '../../components/Alert.jsx';
import Field from '../../components/Field.jsx';
import { usePageTitle } from '../../hooks/usePageTitle.js';

const EMPTY = { current_password: '', password: '', password_confirmation: '' };

/**
 * Changement de mot de passe : PUT /api/v1/account/password. Ancien mot de passe obligatoire ;
 * 5 échecs -> blocage 15 minutes (429). Après le changement, la session est régénérée : nouveau jeton CSRF.
 */
export default function PasswordPage() {
    usePageTitle('Change password');
    const [form, setForm] = useState(EMPTY);
    const [errors, setErrors] = useState({});
    const [message, setMessage] = useState(null);
    const [saving, setSaving] = useState(false);

    const bind = (name) => ({ name, value: form[name], onChange: (e) => setForm((f) => ({ ...f, [name]: e.target.value })) });

    async function submit(event) {
        event.preventDefault();
        setSaving(true);
        setErrors({});
        setMessage(null);
        try {
            const data = await api('/account/password', { method: 'PUT', body: form });
            setCsrfToken(data.csrf_token);
            setForm(EMPTY);
            setMessage({ type: 'success', text: 'Your password has been changed.' });
        } catch (err) {
            setErrors(err.fields || {});
            setMessage({ type: 'error', text: err.status === 422 ? 'Please correct the highlighted fields.' : err.message });
            setForm((f) => ({ ...f, current_password: '' }));
        } finally {
            setSaving(false);
        }
    }

    return (
        <section className="form-page form-narrow">
            <h1>Change password</h1>
            <form className="form" onSubmit={submit} noValidate>
                <Field id="current_password" label="Current password" error={errors.current_password}>
                    <input type="password" required autoComplete="current-password" {...bind('current_password')} />
                </Field>
                <Field id="password" label="New password" hint="(8 characters minimum, not your email)" error={errors.password}>
                    <input type="password" minLength={8} required autoComplete="new-password" {...bind('password')} />
                </Field>
                <Field id="password_confirmation" label="Confirm new password" error={errors.password_confirmation}>
                    <input type="password" minLength={8} required autoComplete="new-password" {...bind('password_confirmation')} />
                </Field>
                {message && <Alert type={message.type}>{message.text}</Alert>}
                <button type="submit" className="button" disabled={saving}>{saving ? 'Saving…' : 'Change password'}</button>
            </form>
        </section>
    );
}
