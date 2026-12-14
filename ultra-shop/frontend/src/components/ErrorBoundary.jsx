import { Component } from 'react';
import { Link } from 'react-router';

/**
 * Filet de sécurité : une erreur de rendu affiche une page propre au lieu d'un écran blanc.
 * Aucun détail technique n'est montré à l'écran (il reste dans la console du navigateur).
 * resetKey : la page change (navigation) -> l'erreur est oubliée.
 */
export default class ErrorBoundary extends Component {
    constructor(props) {
        super(props);
        this.state = { failed: false, resetKey: props.resetKey };
    }

    static getDerivedStateFromError() {
        return { failed: true };
    }

    static getDerivedStateFromProps(props, state) {
        return props.resetKey !== state.resetKey ? { failed: false, resetKey: props.resetKey } : null;
    }

    componentDidCatch(error) {
        console.error(error); // eslint-disable-line no-console
    }

    render() {
        if (!this.state.failed) {
            return this.props.children;
        }
        return (
            <section className="error-page" role="alert">
                <p className="error-code">Oops</p>
                <h1>Something went wrong</h1>
                <p className="muted">This page could not be displayed. Please reload it or try again in a few minutes.</p>
                <p className="error-actions">
                    <button type="button" className="button" onClick={() => window.location.reload()}>Reload the page</button>
                    <Link className="button button-link" to="/">Back to home</Link>
                </p>
            </section>
        );
    }
}
