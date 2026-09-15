import inertia from '@inertiajs/vite';
import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

const vitePort = Number(process.env.VITE_PORT ?? 5173);
const hmrClientPort = Number(process.env.VITE_HMR_CLIENT_PORT ?? vitePort);
const hmrPath = process.env.VITE_HMR_PATH ?? '/vite-hmr';
const usePolling = process.env.VITE_USE_POLLING === 'true';
const corsOrigins = (process.env.VITE_CORS_ORIGINS ?? '')
    .split(',')
    .map((origin) => origin.trim())
    .filter(Boolean);

export default defineConfig({
    cacheDir: process.env.VITE_CACHE_DIR ?? 'node_modules/.vite',
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.ts'],
            refresh: true,
        }),
        vue(),
        inertia({ ssr: false }),
        tailwindcss(),
    ],
    server: {
        host: process.env.VITE_HOST ?? '127.0.0.1',
        port: vitePort,
        strictPort: true,
        origin: process.env.VITE_ORIGIN,
        cors: corsOrigins.length > 0 ? { origin: corsOrigins } : undefined,
        hmr: {
            host: process.env.VITE_HMR_HOST ?? 'localhost',
            clientPort: hmrClientPort,
            path: hmrPath,
        },
        watch: {
            ignored: ['**/storage/framework/views/**'],
            usePolling,
            interval: usePolling ? 500 : undefined,
        },
    },
});
