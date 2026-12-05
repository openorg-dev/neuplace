import { defineConfig } from 'vite'
import laravel from 'laravel-vite-plugin'
import tailwindcss from '@tailwindcss/vite'

export default defineConfig(({ mode }) => ({
  base: '/build/',
  plugins: [
    laravel({
      input: [
        'resources/css/app.css',
        'resources/js/app.js',
      ],
      refresh: ['resources/views/**/*'],
    }),
    tailwindcss(),
  ],
  server: mode === 'local' ? {
    host: '0.0.0.0',
    port: 5173,
    cors: true,
  } : undefined,
}))
