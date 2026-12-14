/*
 * Teintes des coloris (noms de product_variants.color) pour les pastilles et les visuels de remplacement.
 * Nom inconnu : teinte stable tirée d'une palette sourde, à partir du texte.
 */
const NAMED = {
    black: '#24221f', white: '#efebe3', ivory: '#ede6d6', cream: '#ebe2cf', ecru: '#e4dac4', offwhite: '#ece6da',
    grey: '#9b968d', gray: '#9b968d', lightgrey: '#c5c0b6', charcoal: '#3b3935', silver: '#bdbab3',
    navy: '#25304a', indigo: '#2f3a63', blue: '#4f6d8f', lightblue: '#a9bfd4', denim: '#45607e', sky: '#9fb8cf',
    green: '#435b4a', olive: '#6b6a44', khaki: '#a39770', sage: '#9aa58b', forest: '#2f4536',
    beige: '#d6c8ae', sand: '#d9c9a8', camel: '#b68d5e', tan: '#b99a72', brown: '#6a4a35', chocolate: '#4a3226', taupe: '#8c7f70',
    red: '#9a2f2a', burgundy: '#5f2230', wine: '#5a2130', rust: '#a2522f', terracotta: '#b0603f',
    pink: '#e2bfc0', rose: '#d9a3a5', blush: '#e8cdc6', lilac: '#c5b6d6', purple: '#5c4a7a',
    yellow: '#e3c869', mustard: '#c39a33', orange: '#d0773b', stone: '#cfc7b9', natural: '#e3d8c4',
};

const PALETTE = ['#d9cbb6', '#c9d0c2', '#c6cfda', '#e1cbc7', '#d4cde0', '#e3dac2', '#c8dad6', '#d8c8bb', '#bfc4b8', '#d3c3b0'];

function hash(text) {
    let h = 0;
    for (const char of text) h = (h * 31 + char.charCodeAt(0)) % 1000003;
    return h;
}

/** Couleur CSS d'un coloris ("Navy", "Light Grey"…), ou null si le nom est inconnu. */
export function namedColor(name) {
    if (!name) return null;
    const key = name.toLowerCase().replace(/[^a-z]/g, '');
    if (NAMED[key]) return NAMED[key];
    // "Washed Black", "Dark Navy" : dernier mot connu
    const words = name.toLowerCase().split(/[^a-z]+/).filter(Boolean).reverse();
    for (const word of words) {
        if (NAMED[word]) return NAMED[word];
    }
    return null;
}

/** Teinte stable pour un texte (nom de produit) quand le coloris est inconnu. */
export function toneFor(text) {
    return PALETTE[hash(text || 'ultra') % PALETTE.length];
}

/** Texte lisible sur une couleur de fond : encre ou papier (luminance relative). */
export function inkOn(hex) {
    const v = hex.replace('#', '');
    const [r, g, b] = [0, 2, 4].map((i) => {
        const c = parseInt(v.slice(i, i + 2), 16) / 255;
        return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
    });
    const luminance = 0.2126 * r + 0.7152 * g + 0.0722 * b;
    return luminance > 0.18 ? '#16140f' : '#f7f4ee';
}
