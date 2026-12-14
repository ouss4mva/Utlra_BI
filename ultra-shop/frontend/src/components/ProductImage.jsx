import { useState } from 'react';
import { asset } from '../boot.js';
import { inkOn, namedColor, toneFor } from '../utils/colors.js';

/*
 * Visuel produit au ratio 4:5, sans jamais d'image cassée.
 * Ordre : image_url du produit (si renseignée), puis public/assets/products/<slug>.jpg, sinon visuel de remplacement
 * (aplat de la couleur du coloris, trame fine, nom en police d'affichage). L'image ne s'affiche qu'une fois
 * chargée, par-dessus le visuel : la place est réservée (pas de décalage) et un fichier absent ne se voit pas.
 */
const failed = new Set();   // adresses déjà en erreur : on ne les redemande pas
const loaded = new Set();   // adresses déjà chargées : affichées sans fondu

/** "Slim Selvedge Jeans" -> "SS" (vignettes) */
export function initials(name) {
    return (name || '')
        .split(/\s+/)
        .filter((word) => /^[A-Za-z0-9]/.test(word))
        .slice(0, 2)
        .map((word) => word[0].toUpperCase())
        .join('');
}

function sourcesFor(slug, imageUrl) {
    const list = [];
    if (imageUrl) list.push(imageUrl);
    if (slug) list.push(asset(`products/${encodeURIComponent(slug)}.jpg`));
    return [...new Set(list)].filter((src) => !failed.has(src));
}

/**
 * size : card (grilles), large (fiche produit), thumb (panier, récapitulatifs).
 * color : nom du coloris choisi (teinte du visuel) ; caption : petit texte en haut à droite (ex. collection).
 * priority : image au-dessus de la ligne de flottaison (pas de chargement différé).
 */
export default function ProductImage({ name, slug, imageUrl, color = null, caption = null, size = 'card', priority = false, className = '' }) {
    const sources = sourcesFor(slug, imageUrl);
    const key = sources.join('|');
    const [state, setState] = useState({ key, index: 0, ready: false });
    // Nouveau produit : on repart de la première adresse
    const current = state.key === key ? state : { key, index: 0, ready: false };
    const src = sources[current.index] ?? null;
    const ready = current.ready || (src !== null && loaded.has(src));

    const background = namedColor(color) ?? toneFor(name);
    const ink = inkOn(background);

    function handleError() {
        failed.add(src);
        setState({ key, index: current.index + 1, ready: false });
    }
    function handleLoad() {
        loaded.add(src);
        setState({ key, index: current.index, ready: true });
    }

    return (
        <div
            className={`visual visual-${size}${ready ? ' has-image' : ''} ${className}`.trim()}
            style={{ '--visual-bg': background, '--visual-ink': ink }}
            role="img"
            aria-label={color ? `${name}, ${color}` : name}
        >
            <div className="visual-placeholder" aria-hidden="true">
                {size === 'thumb' ? (
                    <span className="visual-initials">{initials(name)}</span>
                ) : (
                    <>
                        <span className="visual-mark">Ultra</span>
                        {caption && <span className="visual-caption">{caption}</span>}
                        <span className="visual-name">{name}</span>
                    </>
                )}
            </div>
            {src && (
                <img
                    key={src}
                    className="visual-img"
                    src={src}
                    alt=""
                    loading={priority ? 'eager' : 'lazy'}
                    decoding="async"
                    fetchPriority={priority ? 'high' : undefined}
                    onLoad={handleLoad}
                    onError={handleError}
                />
            )}
        </div>
    );
}
