/** Surface encadrée d'un filet fin. as : balise (section, aside, article…). tone : plain | stone */
export default function Card({ as: Tag = 'div', tone = 'plain', className = '', children, ...rest }) {
    return <Tag className={`card card-${tone} ${className}`.trim()} {...rest}>{children}</Tag>;
}
