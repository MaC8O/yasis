import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/css/myanmar.css', 'resources/js/apply-form.js', 'resources/js/app.js'],
            refresh: true,
        }),
        tailwindcss(),
    ],
});
