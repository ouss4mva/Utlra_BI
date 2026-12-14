import { useState } from 'react';
import { Link } from 'react-router';
import { useAuth } from '../auth/AuthContext.jsx';
import Alert from '../components/Alert.jsx';
import AuthLayout from '../components/AuthLayout.jsx';
import Field from '../components/Field.jsx';
import Button from '../components/ui/Button.jsx';
import { usePageTitle } from '../hooks/usePageTitle.js';

/** Connexion. La redirection vers ?next= est faite par RequireGuest dès que le client est connecté. */
export default function LoginPage() {
    usePageTitle('Sign in');
    const { login } = useAuth();
    const [email, setEmail] = useState('');
    const [password, setPassword] = useState('');
    const [error, setError] = useState(null);
    const [submitting, setSubmitting] = useState(false);

    async function handleSubmit(event) {
        event.preventDefault();
        setSubmitting(true);
        setError(null);
        try {
            await login(email, password);
        } catch (err) {
            // 422 champ vide, 401 identifiants invalides, 429 trop de tentatives : message de l'API
            const firstField = Object.values(err.fields || {})[0];
            setError(err.status === 422 && firstField ? firstField : err.message);
            setPassword('');
            setSubmitting(false);
        }
    }

    return (
        <AuthLayout
            title="Sign in"
            intro={<>New to Ultra? <Link to="/register">Create an account</Link></>}
            aside={{ title: 'Welcome back.', points: ['Follow your orders and deliveries', 'Request a return in a few clicks', 'Review the pieces you received'] }}
        >
            <Alert type="error">{error}</Alert>

            <form className="form" onSubmit={handleSubmit}>
                <Field id="email" label="Email">
                    <input
                        name="email" type="email" required autoComplete="email"
                        value={email} onChange={(e) => setEmail(e.target.value)}
                    />
                </Field>
                <Field id="password" label="Password">
                    <input
                        name="password" type="password" required autoComplete="current-password"
                        value={password} onChange={(e) => setPassword(e.target.value)}
                    />
                </Field>
                <Button type="submit" size="lg" block loading={submitting}>
                    {submitting ? 'Signing in…' : 'Sign in'}
                </Button>
            </form>
        </AuthLayout>
    );
}
