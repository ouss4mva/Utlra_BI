/* Icônes au trait (20 px, currentColor). Toujours décoratives : le texte ou aria-label du bouton les nomme. */
const PATHS = {
    menu: 'M3 6h14M3 10h14M3 14h14',
    bag: 'M5 7h10l-.8 10H5.8L5 7zM7.5 7V5.5a2.5 2.5 0 0 1 5 0V7',
    user: 'M10 10a3.25 3.25 0 1 0 0-6.5 3.25 3.25 0 0 0 0 6.5zM3.5 17c.8-3 3.3-4.5 6.5-4.5s5.7 1.5 6.5 4.5',
    chevron: 'M5 8l5 5 5-5',
    arrow: 'M4 10h12M11 5l5 5-5 5',
    filter: 'M3 6h14M6 10h8M8.5 14h3',
    check: 'M4.5 10.5l3.5 3.5 7.5-8',
    truck: 'M2.5 5.5h9v8h-9zM11.5 8.5h3l2.5 2.5v2.5h-5.5M5.5 15.5a1.5 1.5 0 1 0 0-.01M14 15.5a1.5 1.5 0 1 0 0-.01',
};

export default function Icon({ name, size = 20, className = '' }) {
    return (
        <svg className={`icon ${className}`.trim()} width={size} height={size} viewBox="0 0 20 20" aria-hidden="true" focusable="false">
            <path d={PATHS[name]} fill="none" stroke="currentColor" strokeWidth="1.4" strokeLinecap="round" strokeLinejoin="round" />
        </svg>
    );
}
