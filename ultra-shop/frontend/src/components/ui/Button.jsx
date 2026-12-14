import { Link } from 'react-router';
import Spinner from './Spinner.jsx';

/*
 * Boutons. variant : primary (plein, accent : action principale), secondary (contour),
 * dark (plein, encre), ghost (texte), link (souligné), danger (contour rouge).
 * size : sm | md | lg. loading : spinner + aria-busy, le libellé reste lisible (le parent le change s'il veut).
 */
export function buttonClass({ variant = 'primary', size = 'md', block = false, loading = false, className = '' } = {}) {
    return ['button', `button-${variant}`, size !== 'md' && `button-${size}`, block && 'button-block', loading && 'is-loading', className]
        .filter(Boolean).join(' ');
}

export default function Button({ variant, size, block, loading = false, className, type = 'button', disabled, children, ...rest }) {
    return (
        <button
            type={type}
            className={buttonClass({ variant, size, block, loading, className })}
            disabled={disabled || loading}
            aria-busy={loading || undefined}
            {...rest}
        >
            {loading && <Spinner size="sm" />}
            {children}
        </button>
    );
}

/** Lien qui a l'apparence d'un bouton (navigation interne). */
export function ButtonLink({ variant, size, block, className, children, ...rest }) {
    return <Link className={buttonClass({ variant, size, block, className })} {...rest}>{children}</Link>;
}
