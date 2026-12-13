import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';

/*
 * Le HTML est toujours servi par PHP (app/Views/spa.php) :
 *  - npm run dev   : PHP charge les modules depuis ce serveur (config frontend.dev_server)
 *  - npm run build : fichiers compilés dans public/build, lus via le manifest (App\Core\Vite)
 */
export default defineConfig({
    plugins: [react()],
    // Chemins relatifs : le site peut tourner dans un sous-dossier (XAMPP)
    base: './',
    build: {
        outDir: '../public/build',
        emptyOutDir: true,
        manifest: true,
        rollupOptions: {
            input: 'src/main.jsx',
        },
    },
    server: {
        port: 5173,
        strictPort: true,
        origin: 'http://localhost:5173',
    },
});
