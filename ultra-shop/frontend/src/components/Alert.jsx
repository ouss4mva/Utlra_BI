/**
 * Message en bandeau dans la page : type success | error | info | warning.
 * Erreur : role="alert" (annoncée tout de suite) ; sinon role="status" (annoncée poliment).
 */
const ICONS = {
    success: 'M5 10.5l3 3 7-7',
    error: 'M10 5v6M10 14.5v.5',
    warning: 'M10 5v6M10 14.5v.5',
    info: 'M10 9v6M10 5.5v.5',
};

export default function Alert({ type = 'info', children, className = '' }) {
    if (!children) {
        return null;
    }
    return (
        <div className={`flash flash-${type} ${className}`.trim()} role={type === 'error' ? 'alert' : 'status'}>
            <svg className="flash-icon" width="20" height="20" viewBox="0 0 20 20" aria-hidden="true" focusable="false">
                <path d={ICONS[type] ?? ICONS.info} stroke="currentColor" strokeWidth="1.75" fill="none" strokeLinecap="round" />
            </svg>
            <div className="flash-body">{children}</div>
        </div>
    );
}
