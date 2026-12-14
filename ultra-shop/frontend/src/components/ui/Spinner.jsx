/** Indicateur de chargement. label : texte lu par les lecteurs d'écran (sinon décoratif). */
export default function Spinner({ size = 'md', label = null }) {
    return (
        <span className={`spinner spinner-${size}`} role={label ? 'status' : undefined} aria-hidden={label ? undefined : 'true'}>
            {label && <span className="visually-hidden">{label}</span>}
        </span>
    );
}
