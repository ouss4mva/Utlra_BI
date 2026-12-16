import { useId, useRef } from 'react';
import { createPortal } from 'react-dom';
import { useDialog } from '../../hooks/useDialog.js';

/*
 * Fenêtres au-dessus de la page, rendues dans <body>. Focus piégé, Échap ferme, retour du focus
 * sur le bouton d'ouverture (hook useDialog). Rien n'est rendu quand elles sont fermées.
 */

/** Fenêtre de dialogue centrée (confirmation). */
export function Modal({ open, onClose, title, children, footer = null, size = 'sm', role = 'dialog' }) {
    const ref = useRef(null);
    const titleId = useId();
    useDialog(ref, open, onClose);
    if (!open) return null;
    return createPortal(
        <div className="overlay overlay-center" onMouseDown={(e) => e.target === e.currentTarget && onClose?.()}>
            <div ref={ref} className={`modal modal-${size}`} role={role} aria-modal="true" aria-labelledby={titleId} tabIndex={-1}>
                <div className="modal-head">
                    <h2 id={titleId} className="modal-title">{title}</h2>
                    <CloseButton onClick={onClose} />
                </div>
                <div className="modal-body">{children}</div>
                {footer && <div className="modal-foot">{footer}</div>}
            </div>
        </div>,
        document.body,
    );
}

/** Panneau latéral (panier rapide, menu mobile). side : right | left. */
export function Drawer({ open, onClose, title, children, footer = null, side = 'right', className = '' }) {
    const ref = useRef(null);
    const titleId = useId();
    useDialog(ref, open, onClose);
    if (!open) return null;
    return createPortal(
        <div className="overlay" onMouseDown={(e) => e.target === e.currentTarget && onClose?.()}>
            <div ref={ref} className={`drawer drawer-${side} ${className}`.trim()} role="dialog" aria-modal="true" aria-labelledby={titleId} tabIndex={-1}>
                <div className="drawer-head">
                    <h2 id={titleId} className="drawer-title">{title}</h2>
                    <CloseButton onClick={onClose} />
                </div>
                <div className="drawer-body">{children}</div>
                {footer && <div className="drawer-foot">{footer}</div>}
            </div>
        </div>,
        document.body,
    );
}

export function CloseButton({ onClick, label = 'Close' }) {
    return (
        <button type="button" className="icon-button" onClick={onClick} aria-label={label}>
            <svg width="20" height="20" viewBox="0 0 20 20" aria-hidden="true" focusable="false">
                <path d="M4 4l12 12M16 4L4 16" stroke="currentColor" strokeWidth="1.5" fill="none" />
            </svg>
        </button>
    );
}
