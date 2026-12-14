/*
 * Contrôles de formulaire. Ils ne font qu'appliquer le style : valeurs, noms et événements passent tels quels.
 * Dans un <Field>, l'id, aria-invalid et aria-describedby sont ajoutés par Field.
 */
const cls = (base, className) => (className ? `${base} ${className}` : base);

export function Input({ className, ...rest }) {
    return <input className={cls('input', className)} {...rest} />;
}

export function Select({ className, children, ...rest }) {
    return <select className={cls('input select', className)} {...rest}>{children}</select>;
}

export function Textarea({ className, ...rest }) {
    return <textarea className={cls('input textarea', className)} {...rest} />;
}

/** Case à cocher avec son libellé (zone cliquable de 44 px). */
export function Checkbox({ id, label, className, ...rest }) {
    return (
        <label className={cls('check', className)} htmlFor={id}>
            <input id={id} type="checkbox" className="check-input" {...rest} />
            <span className="check-label">{label}</span>
        </label>
    );
}

/** Bouton radio avec son libellé. */
export function Radio({ id, label, className, ...rest }) {
    return (
        <label className={cls('check check-radio', className)} htmlFor={id}>
            <input id={id} type="radio" className="check-input" {...rest} />
            <span className="check-label">{label}</span>
        </label>
    );
}
