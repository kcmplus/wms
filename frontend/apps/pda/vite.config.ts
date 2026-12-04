import { fileURLToPath } from 'node:url';
import vue from '@vitejs/plugin-vue';
import { defineConfig } from 'vite';

export default defineConfig(({ command }) => ({
  plugins: [vue()],
  base: command === 'build' ? '/build/pda/' : '/pda/',
  server: { port: 5174, strictPort: true, proxy: { '/api': process.env.WMS_API_ORIGIN || 'http://127.0.0.1:8000' } },
  build: { outDir: fileURLToPath(new URL('../../../backend/public/build/pda', import.meta.url)), emptyOutDir: true },
}));
