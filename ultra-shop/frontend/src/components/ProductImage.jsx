/*
 * Image du produit, ou bloc coloré avec ses initiales si image_url est vide.
 */
const PALETTE = ['#d9c7b8', '#c8d3c0', '#c3cfdc', '#e3c9c9', '#d6cfe3', '#e6dcc0', '#c9dedb', '#dccbbd'];

/** "Slim Selvedge Jeans" -> "SS" */
export function initials(name) {
    return name
        .split(/\s+/)
        .filter((word) => /^[A-Za-z0-9]/.test(word))
        .slice(0, 2)
        .map((word) => word[0].toUpperCase())
        .join('');
}

/** Couleur stable pour un même nom. */
function colorFor(name) {
    let hash = 0;
    for (const char of name) {
        hash = (hash * 31 + char.charCodeAt(0)) % 1000003;
    }
    return PALETTE[hash % PALETTE.length];
}

export default function ProductImage({ name, imageUrl, size = 'card' }) {
    if (imageUrl) {
        return <img className={`product-image product-image-${size}`} src={imageUrl} alt={name} loading="lazy" />;
    }
    return (
        <div className={`product-image product-image-${size} is-placeholder`} style={{ background: colorFor(name) }} role="img" aria-label={name}>
            <span>{initials(name)}</span>
        </div>
    );
}
