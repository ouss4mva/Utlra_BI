import { cloneElement } from 'react';

/**
 * Champ de formulaire : libellé (+ précision courte), contrôle, texte d'aide, message d'erreur.
 * L'aide et l'erreur sont reliées au contrôle par aria-describedby ; l'erreur est annoncée (aria-live).
 *   <Field id="email" label="Email" help="We never share it." error={errors.email}><input ... /></Field>
 */
export default function Field({ id, label, hint, help, error, className = '', children }) {
    const errorId = `${id}-error`;
    const helpId = `${id}-help`;
    const describedBy = [help && helpId, error && errorId].filter(Boolean).join(' ') || undefined;
    const control = cloneElement(children, {
        id,
        className: ['input', children.type === 'select' && 'select', children.type === 'textarea' && 'textarea', children.props.className]
            .filter(Boolean).join(' '),
        'aria-invalid': error ? 'true' : undefined,
        'aria-describedby': describedBy,
    });

    return (
        <div className={`field${error ? ' has-error' : ''} ${className}`.trim()}>
            <label htmlFor={id}>
                {label}
                {hint && <> <span className="hint">{hint}</span></>}
            </label>
            {control}
            {help && <p className="field-help" id={helpId}>{help}</p>}
            {error && <p className="field-error" id={errorId} aria-live="polite">{error}</p>}
        </div>
    );
}
