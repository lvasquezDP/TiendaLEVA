import react from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import {
    defineConfig
} from 'vite';
import tailwindcss from "@tailwindcss/vite";

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.tsx', 'resources/js/pos/main.tsx'],
            ssr: 'resources/js/ssr.jsx',
            refresh: true,
            // El hot file vive fuera de public/ para poder montarlo en Docker
            // junto con el resto del código fuente.
            hotFile: '.vite/hot',
        }),
        react(),
        tailwindcss(),
    ],
    server: {
        host: 'localhost',
        port: 5173,
        strictPort: true,
    },
    esbuild: {
        jsx: 'automatic',
    },
});