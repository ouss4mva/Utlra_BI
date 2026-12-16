import { formatMoney } from '../../utils/format.js';

/**
 * Prix dans sa devise, en chiffres tabulaires. price et compareAt : objets Money de l'API
 * ({ amount en centimes, currency, formatted }). Aucun calcul : on ne fait que mettre en forme.
 * compareAt : ancien prix, barré, affiché seulement s'il est supérieur.
 */
export default function PriceTag({ price, compareAt = null, size = 'md', className = '', prefix = '' }) {
    if (!price) return null;
    const was = compareAt && compareAt.amount > price.amount ? compareAt : null;
    return (
        <span className={`price price-${size}${was ? ' has-discount' : ''} ${className}`.trim()}>
            <span className="price-now">{prefix}{formatMoney(price)}</span>
            {was && (
                <s className="price-was">
                    <span className="visually-hidden">Was </span>{formatMoney(was)}
                </s>
            )}
        </span>
    );
}
