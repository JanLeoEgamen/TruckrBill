import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
                // The page modules (resources/js/pages/*.js) are not listed here: soft-nav.js
                // imports them lazily with import.meta.glob, one chunk each, and a view names
                // the ones it needs with <x-page-module name="..." />.
            ],
            refresh: true,
        }),
    ],
    build: {
        rollupOptions: {
            output: {
                // MapLibre's worker (resources/js/ui/map.js) is a .mjs file, and a browser only starts a module worker
                // from a file served as JavaScript: not every web server (XAMPP's Apache) knows .mjs, every one knows .js.
                assetFileNames: (asset) => (asset.names ?? [asset.name]).some((name) => name?.endsWith('.mjs'))
                    ? 'assets/[name]-[hash].js'
                    : 'assets/[name]-[hash][extname]',
            },
        },
    },
});
