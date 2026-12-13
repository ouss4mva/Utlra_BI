/** Message en bandeau : type success | error | info. */
export default function Alert({ type = 'info', children }) {
    if (!children) {
        return null;
    }
    return (
        <div className={`flash flash-${type}`} role={type === 'error' ? 'alert' : 'status'}>
            {children}
        </div>
    );
}
