import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css', 'resources/js/app.js', 'resources/js/chatbot.js', 'resources/js/alerts.js',
                'resources/css/parroquia-admin.css', 'resources/js/parroquia-admin.js', 'resources/js/secretaria-dashboard.js',
                'resources/js/alumnos-comunidad.js',
            ],
            refresh: true,
        }),
    ],
});
