import { defineConfig } from 'vite';
import inertia from '@inertiajs/vite';
import vue from '@vitejs/plugin-vue';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';

const vitePort = Number(process.env.VITE_PORT ?? 5173);
const hmrClientPort = Number(process.env.VITE_HMR_CLIENT_PORT ?? vitePort);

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
        vue(),
        inertia(),
        tailwindcss(),
    ],
    server: {
        host: process.env.VITE_HOST ?? '127.0.0.1',
        port: vitePort,
        strictPort: true,
        hmr: {
            host: process.env.VITE_HMR_HOST ?? 'localhost',
            clientPort: hmrClientPort,
        },
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
