import { useEffect, useRef } from 'react';

const FOCUSABLE = 'a[href], button:not([disabled]), input:not([disabled]):not([type=hidden]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

let openCount = 0;

// Dernier élément ayant reçu le focus : un bouton désactivé pendant un chargement (ex. « Add to cart »)
// perd le focus au profit de <body> ; c'est alors lui qui ouvre la fenêtre et qui doit le récupérer.
let lastFocused = null;
if (typeof document !== 'undefined') {
    document.addEventListener('focusin', (event) => { lastFocused = event.target; }, true);
}

/**
 * Comportement commun des fenêtres (Modal, Drawer) quand open = true :
 *  - le focus va dans la fenêtre et y reste (Tab / Maj+Tab bouclent) ;
 *  - Échap ferme ;
 *  - le défilement de la page est bloqué ;
 *  - à la fermeture, le focus revient sur l'élément qui l'avait ouverte.
 */
export function useDialog(ref, open, onClose) {
    const closeRef = useRef(onClose);
    closeRef.current = onClose;

    useEffect(() => {
        if (!open || !ref.current) {
            return undefined;
        }
        const container = ref.current;
        const opener = document.activeElement && document.activeElement !== document.body ? document.activeElement : lastFocused;
        const focusables = () => [...container.querySelectorAll(FOCUSABLE)].filter((el) => el.offsetParent !== null || el === document.activeElement);

        // Premier champ marqué data-autofocus, sinon la fenêtre elle-même
        const first = container.querySelector('[data-autofocus]') ?? container;
        first.focus({ preventScroll: true });

        function onKeyDown(event) {
            if (event.key === 'Escape') {
                event.stopPropagation();
                closeRef.current?.();
                return;
            }
            if (event.key !== 'Tab') {
                return;
            }
            const items = focusables();
            if (items.length === 0) {
                event.preventDefault();
                container.focus();
                return;
            }
            const firstItem = items[0];
            const lastItem = items[items.length - 1];
            if (event.shiftKey && (document.activeElement === firstItem || document.activeElement === container)) {
                event.preventDefault();
                lastItem.focus();
            } else if (!event.shiftKey && document.activeElement === lastItem) {
                event.preventDefault();
                firstItem.focus();
            }
        }

        container.addEventListener('keydown', onKeyDown);
        openCount += 1;
        document.body.classList.add('is-locked');
        return () => {
            container.removeEventListener('keydown', onKeyDown);
            openCount -= 1;
            if (openCount === 0) {
                document.body.classList.remove('is-locked');
            }
            if (opener instanceof HTMLElement && document.contains(opener)) {
                opener.focus({ preventScroll: true });
            }
        };
    }, [open, ref]);
}
