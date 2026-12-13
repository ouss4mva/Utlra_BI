import { cloneElement } from 'react';

/**
 * Champ de formulaire : libellé, contrôle, message d'erreur relié (aria-describedby).
 *   <Field id="email" label="Email" error={errors.email}><input ... /></Field>
 */
export default function Field({ id, label, hint, error, className = '', children }) {
    const errorId = `${id}-error`;
    const control = cloneElement(children, {
        id,
        'aria-invalid': error ? 'true' : undefined,
        'aria-describedby': error ? errorId : undefined,
    });

    return (
        <div className={`field ${className}`.trim()}>
            <label htmlFor={id}>
                {label}
                {hint && <> <span className="hint">{hint}</span></>}
            </label>
            {control}
            {error && <p className="field-error" id={errorId}>{error}</p>}
        </div>
    );
}
