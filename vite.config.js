import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';
import { VitePWA } from 'vite-plugin-pwa';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
            fonts: [
                bunny('Instrument Sans', {
                    weights: [400, 500, 600, 700],
                }),
            ],
        }),
        tailwindcss(),
        vue(),

        /*
         * La app del repartidor se instala en el celular desde el
         * navegador: nada de Play Store ni de pasar un .apk por WhatsApp.
         */
        VitePWA({
            registerType: 'autoUpdate',
            injectRegister: 'inline',
            manifest: {
                name: 'AquaGestión',
                short_name: 'AquaGestión',
                description: 'Sistema para purificadoras de agua',
                lang: 'es',
                start_url: '/ruta',
                scope: '/',
                display: 'standalone',
                orientation: 'portrait',
                background_color: '#0a2232',
                theme_color: '#0a2232',
                icons: [
                    { src: '/icono-192.png', sizes: '192x192', type: 'image/png' },
                    { src: '/icono-512.png', sizes: '512x512', type: 'image/png' },
                    { src: '/icono-512.png', sizes: '512x512', type: 'image/png', purpose: 'maskable' },
                ],
            },
            workbox: {
                // El documento y los assets quedan guardados para que la app
                // abra sin señal; lo de la API lo maneja Dexie, no el caché.
                navigateFallback: '/',
                navigateFallbackDenylist: [/^\/api\//],
                globPatterns: ['**/*.{js,css,html,woff2,png,svg}'],
                runtimeCaching: [
                    {
                        urlPattern: ({ url }) => url.pathname.startsWith('/api/'),
                        handler: 'NetworkOnly',
                    },
                ],
            },
            devOptions: {
                enabled: false,
            },
        }),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
