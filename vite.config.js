import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    // Il sito non usa variabili VITE_: l'installazione compila con un utente che non può leggere il .env
    // e indica qui una cartella vuota (UC_VITE_ENV_DIR).
    envDir: process.env.UC_VITE_ENV_DIR || undefined,
    plugins: [
        laravel({
            input: ['resources/css/site.css', 'resources/css/admin.css', 'resources/js/admin.js'],
            refresh: true,
        }),
    ],
    build: {
        // Niente file .map in produzione: il codice sorgente non viene pubblicato.
        sourcemap: false,
    },
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
