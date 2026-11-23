import { defineConfig } from 'vite';
import tailwindcss from '@tailwindcss/vite';
import Symfony from '@symfony/reprise/vite';

export default defineConfig({
    input: {
        app: './assets/app.js',
    },
    plugins: [
        tailwindcss(),
        Symfony({
            // Overridable so `npm run build:check` does not overwrite public/build (used by the dev server)
            outputPath: process.env.REPRISE_OUTPUT_PATH ?? 'public/build',
            publicPath: '/build',
            stimulus: './assets/controllers.json',
        }),
    ],
});
