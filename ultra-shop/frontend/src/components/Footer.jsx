import { boot } from '../boot.js';

export default function Footer() {
    return (
        <footer className="site-footer">
            <div className="container footer-inner">
                <p>&copy; {new Date().getFullYear()} {boot.appName}. Fictional brand — university Business Intelligence project.</p>
                <p className="muted">5 countries · prices in EUR, GBP and USD.</p>
            </div>
        </footer>
    );
}
