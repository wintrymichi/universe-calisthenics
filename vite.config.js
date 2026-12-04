import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    // Il sito non usa variabili VITE_: l'installazione compila con un utente che non può leggere il .env
    // e indica qui una cartella vuota (UC_VITE_ENV_DIR).
    envDir: process.env.UC_VITE_ENV_DIR || undefined,
    plugins: [
        laravel({
            input: ['resources/css/site.css', 'resources/css/admin.css', 'resources/js/admin.js', 'resources/js/pdf-viewer.js', 'resources/js/analytics.js'],
            refresh: true,
        }),
    ],
    build: {
        // Niente file .map in produzione: il codice sorgente non viene pubblicato.
        sourcemap: false,
        rollupOptions: {
            output: {
                // Il worker di PDF.js esce come .mjs: si rinomina in .js, che ogni server web invia
                // con il tipo JavaScript (senza, il browser rifiuta di avviare il worker).
                assetFileNames: (asset) => (asset.names?.[0] ?? asset.name ?? '').endsWith('.mjs')
                    ? 'assets/[name]-[hash].js'
                    : 'assets/[name]-[hash][extname]',
            },
        },
    },
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
