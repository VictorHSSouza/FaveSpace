import { defineConfig, loadEnv } from 'vite';
import vue from '@vitejs/plugin-vue';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig(({ mode }) => {
  const env = loadEnv(mode, process.cwd(), '');
  const target = env.VITE_DEV_API_TARGET || 'http://127.0.0.1:8000';
  const realtime = env.VITE_DEV_REALTIME_TARGET || 'http://127.0.0.1:8078';
  const proxy = {
    '/api': { target, changeOrigin: true },
    '/sanctum': { target, changeOrigin: true },
    // Link público da tier list: a API serve a página com a prévia (Open Graph).
    '/share': { target, changeOrigin: true },
    // Tempo real (Laravel Reverb): WebSocket em /app/{chave}.
    '/app/': { target: realtime, ws: true },
  };

  return {
    plugins: [vue(), tailwindcss()],
    resolve: { alias: { '@': new URL('./src', import.meta.url).pathname } },
    server: { port: 3000, strictPort: true, proxy, watch: { ignored: ['**/.local/**'] } },
    preview: { proxy },
    build: { target: 'es2022' },
    test: { environment: 'jsdom', include: ['tests/**/*.test.ts'] },
  };
});
