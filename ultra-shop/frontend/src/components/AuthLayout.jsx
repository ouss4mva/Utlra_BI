import { Link } from 'react-router';
import Icon from './ui/Icon.jsx';

/**
 * Mise en page des écrans de connexion et d'inscription : zone de marque (affiche) et zone du formulaire.
 * Sur mobile, la zone de marque se réduit à un bandeau au-dessus du formulaire.
 */
export default function AuthLayout({ title, intro, aside, wide = false, children }) {
    return (
        <section className={`auth-page${wide ? ' auth-page-wide' : ''}`}>
            <div className="auth-aside">
                <Link to="/" className="auth-wordmark" aria-label="Ultra, home">ULTRA</Link>
                <p className="auth-aside-title">{aside.title}</p>
                <ul className="auth-perks">
                    {aside.points.map((p) => <li key={p}><Icon name="check" size={16} /> {p}</li>)}
                </ul>
            </div>
            <div className="auth-panel">
                <h1>{title}</h1>
                {intro && <p className="auth-intro muted">{intro}</p>}
                {children}
            </div>
        </section>
    );
}
