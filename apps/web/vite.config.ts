import { defineConfig, loadEnv } from 'vite';
import vue from '@vitejs/plugin-vue';
import tailwindcss from '@tailwindcss/vite';
export default defineConfig(({ mode }) => {
  const env = loadEnv(mode, process.cwd(), '');
  const target = env.VITE_DEV_API_TARGET || 'http://127.0.0.1:8000';
  return {
    plugins: [vue(), tailwindcss()],
    server: {
      port: 3000,
      strictPort: true,
      proxy: { '/api': { target, changeOrigin: true }, '/sanctum': { target, changeOrigin: true } },
      watch: { ignored: ['**/test-results/**', '**/playwright-report/**', '**/.local/**'] },
    },
    preview: {
      proxy: { '/api': { target, changeOrigin: true }, '/sanctum': { target, changeOrigin: true } },
    },
    build: { target: 'es2022' },
  };
});
