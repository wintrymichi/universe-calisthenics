import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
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
