import { copyFileSync, mkdirSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';

/**
 * Mirrors the compiled app CSS to a stable, Git-trackable static file
 * (`public/css/sales-portal.css`) so servers deployed without Node/`public/build`
 * continue serving compiled local Tailwind styles without ViteManifestNotFoundException.
 */
function syncFallbackSalesCss() {
    return {
        name: 'sync-fallback-sales-css',
        writeBundle(options, bundle) {
            const cssAsset = Object.values(bundle).find(
                (chunk) => chunk.type === 'asset' && chunk.fileName.endsWith('.css') && chunk.fileName.includes('app-'),
            );

            if (!cssAsset) {
                return;
            }

            const source = resolve(options.dir || 'public/build', cssAsset.fileName);
            const destination = resolve('public/css/sales-portal.css');
            mkdirSync(dirname(destination), { recursive: true });
            copyFileSync(source, destination);
        },
    };
}

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
            fonts: [
                bunny('Instrument Sans', {
                    weights: [400, 500, 600],
                }),
            ],
        }),
        tailwindcss(),
        syncFallbackSalesCss(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
