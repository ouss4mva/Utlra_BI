import { namedColor, toneFor } from '../../utils/colors.js';

/**
 * Pastilles de tailles. sizes : [{ variant_id, size, available, low_stock }] (API).
 * Taille épuisée : visible, barrée, désactivée. Dernières pièces : petit point + annonce.
 */
export function SizeSelector({ sizes, value, onChange, legend = 'Size', describedBy }) {
    return (
        <fieldset className="option-group" aria-describedby={describedBy}>
            <legend className="option-legend">{legend}</legend>
            <div className="size-grid">
                {sizes.map((s) => {
                    const state = !s.available ? 'sold out' : s.low_stock ? 'last pieces' : null;
                    return (
                        <button
                            key={s.variant_id}
                            type="button"
                            className={`chip chip-size${s.variant_id === value ? ' is-selected' : ''}${s.available ? '' : ' is-soldout'}${s.low_stock && s.available ? ' is-low' : ''}`}
                            disabled={!s.available}
                            aria-pressed={s.variant_id === value}
                            aria-label={state ? `${s.size}, ${state}` : s.size}
                            title={state ? state[0].toUpperCase() + state.slice(1) : undefined}
                            onClick={() => onChange(s.variant_id)}
                        >
                            {s.size}
                        </button>
                    );
                })}
            </div>
        </fieldset>
    );
}

/** Pastilles de coloris. colors : [{ color, available }] (API). */
export function ColorSwatches({ colors, value, onChange, legend = 'Colour' }) {
    return (
        <fieldset className="option-group">
            <legend className="option-legend">{legend}: <span className="option-value">{value ?? '—'}</span></legend>
            <div className="swatches">
                {colors.map((c) => (
                    <button
                        key={c.color}
                        type="button"
                        className={`swatch${c.color === value ? ' is-selected' : ''}${c.available ? '' : ' is-soldout'}`}
                        aria-pressed={c.color === value}
                        title={c.available ? c.color : `${c.color} (sold out)`}
                        onClick={() => onChange(c.color)}
                    >
                        <span className="swatch-dot" style={{ background: namedColor(c.color) ?? toneFor(c.color) }} aria-hidden="true" />
                        {/* Nom lisible par les lecteurs d'écran (et par le texte du bouton) */}
                        <span className="visually-hidden">{c.color}</span>
                        {!c.available && <span className="visually-hidden">, sold out</span>}
                    </button>
                ))}
            </div>
        </fieldset>
    );
}

/** Quantité : − valeur +. Les bornes viennent de l'appelant (limites de l'API). */
export function QuantityStepper({ value, min = 1, max = 10, onChange, disabled = false, label = 'Quantity', className = '' }) {
    return (
        <div className={`qty stepper ${className}`.trim()} role="group" aria-label={label}>
            <button type="button" disabled={disabled || value <= min} onClick={() => onChange(value - 1)} aria-label="Decrease quantity">−</button>
            <span aria-live="polite" className="stepper-value">{value}</span>
            <button type="button" disabled={disabled || value >= max} onClick={() => onChange(value + 1)} aria-label="Increase quantity">+</button>
        </div>
    );
}

/** Note sur 5 en étoiles (affichage). value décimal accepté (4.3 -> 4 pleines et 1 partielle). */
export function RatingStars({ value, size = 'md', label = true }) {
    const v = Math.max(0, Math.min(5, Number(value) || 0));
    return (
        <span className={`stars stars-${size}`} role="img" aria-label={`${v} out of 5`}>
            <span className="stars-track" aria-hidden="true">★★★★★</span>
            <span className="stars-fill" aria-hidden="true" style={{ width: `${(v / 5) * 100}%` }}>★★★★★</span>
            {label === 'value' && <span className="stars-value" aria-hidden="true">{v.toFixed(1)}</span>}
        </span>
    );
}
