import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import react from '@vitejs/plugin-react';
import tailwindcss from '@tailwindcss/vite';
import path from 'path';

export default defineConfig({
  plugins: [
    laravel({
      input: [
        'resources/css/inertia.css',
        'resources/js/inertia.tsx',
      ],
      refresh: true,
    }),
    react(),
    tailwindcss(),
  ],
  resolve: {
    alias: {
      '@': path.resolve(__dirname, 'resources/js'),
      '@resources': path.resolve(__dirname, 'resources'),
    },
  },
  json: {
    stringify: true,
  },
  build: {
    commonjsOptions: {
      include: [/node_modules/],
    },
  },
});
