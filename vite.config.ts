import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import { defineConfig } from 'vite';
import path from "node:path";

const testbenchCommand = path.join(__dirname, 'vendor', 'bin', 'testbench');
const testbenchPublicDir = path.join(__dirname, 'vendor', 'orchestra', 'testbench-core', 'laravel', 'public');
const resourcesDir = path.join(__dirname, 'resources');

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.tsx'],
            ssr: 'resources/js/ssr.tsx',
            refresh: true,
            hotFile: path.join(testbenchPublicDir, 'hot'),
        }),
        react({
            babel: {
                plugins: ['babel-plugin-react-compiler'],
            },
        }),
        tailwindcss(),
        wayfinder({
            path: resourcesDir + '/js',
            command: `${testbenchCommand} wayfinder:generate`,
        }),
    ],
    esbuild: {
        jsx: 'automatic',
    },
});
